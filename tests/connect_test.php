<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_gradedrive;

/**
 * Tests for the teacher connect flow: redirect checks, PKCE and one-time codes.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gradedrive\connect
 */
final class connect_test extends \advanced_testcase {
    /** @var string A valid PKCE verifier. */
    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    /** @var string The callback for https://gradedrive.example. */
    private const CALLBACK = 'https://gradedrive.example/api/v1/integrations/moodle/callback';

    /**
     * Enables GradeDrive at https://gradedrive.example and returns a teacher with a token.
     *
     * @return array [user, token record]
     */
    private function connected_teacher(): array {
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        setup::enable();
        $user = $this->getDataGenerator()->create_user();
        return [$user, connect::issue_token($user)];
    }

    /**
     * Only GradeDrive's own callback on the configured address is allowed.
     */
    public function test_is_allowed_redirect_uri(): void {
        $this->resetAfterTest();
        $this->assertFalse(connect::is_allowed_redirect_uri(self::CALLBACK), 'No GradeDrive URL set');
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        $this->assertTrue(connect::is_allowed_redirect_uri(self::CALLBACK));
        $this->assertTrue(connect::is_allowed_redirect_uri('https://gradedrive.example:443/api/v1/integrations/moodle/callback'));
        $refused = [
            'http://gradedrive.example/api/v1/integrations/moodle/callback',
            'https://gradedrive.example.evil.test/api/v1/integrations/moodle/callback',
            'https://gradedrive.example:8443/api/v1/integrations/moodle/callback',
            'https://user@gradedrive.example/api/v1/integrations/moodle/callback',
            self::CALLBACK . '?next=https://evil.test',
            self::CALLBACK . '#x',
            'https://gradedrive.example/somewhere/else',
            'https://gradedrive.example/api/v1/integrations/moodle/../moodle/callback',
            'https://gradedrive.example/api/v1/integrations/moodle/%2e%2e/callback',
            'javascript:alert(1)',
        ];
        foreach ($refused as $uri) {
            $this->assertFalse(connect::is_allowed_redirect_uri($uri), $uri);
        }
    }

    /**
     * The S256 challenge matches RFC 7636's example, and malformed values are refused.
     */
    public function test_pkce(): void {
        $this->assertSame('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', connect::challenge_for(self::VERIFIER));
        $this->assertTrue(connect::is_valid_challenge(connect::challenge_for(self::VERIFIER)));
        $this->assertTrue(connect::is_valid_verifier(self::VERIFIER));
        $this->assertFalse(connect::is_valid_verifier('short'));
        $this->assertFalse(connect::is_valid_verifier(str_repeat('a', 129)));
        $this->assertFalse(connect::is_valid_challenge(str_repeat('a', 42)));
        $this->assertFalse(connect::is_valid_challenge(str_repeat('a', 42) . '='));
    }

    /**
     * A code is redeemed once with the right verifier and redirect_uri; the code itself is never stored.
     */
    public function test_redeem_code_once(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $token] = $this->connected_teacher();
        $code = connect::issue_code($user->id, $token->id, self::CALLBACK, connect::challenge_for(self::VERIFIER));
        $this->assertFalse($DB->record_exists('local_gradedrive_codes', ['codehash' => $code]));

        $result = connect::redeem_code($code, self::VERIFIER, self::CALLBACK);
        $this->assertNotNull($result);
        [$gottoken, $gotuser] = $result;
        $this->assertEquals($token->id, $gottoken->id);
        $this->assertEquals($user->id, $gotuser->id);
        $this->assertNull(connect::redeem_code($code, self::VERIFIER, self::CALLBACK), 'A code works only once');
    }

    /**
     * A wrong verifier or redirect_uri fails and still uses up the code.
     */
    public function test_redeem_code_refusals(): void {
        $this->resetAfterTest();
        [$user, $token] = $this->connected_teacher();
        $challenge = connect::challenge_for(self::VERIFIER);
        $otherverifier = str_repeat('b', 43);

        $code = connect::issue_code($user->id, $token->id, self::CALLBACK, $challenge);
        $this->assertNull(connect::redeem_code($code, $otherverifier, self::CALLBACK));
        $this->assertNull(connect::redeem_code($code, self::VERIFIER, self::CALLBACK), 'A failed attempt uses up the code');

        $code = connect::issue_code($user->id, $token->id, self::CALLBACK, $challenge);
        $this->assertNull(connect::redeem_code($code, self::VERIFIER, 'https://gradedrive.example/other'));

        $this->assertNull(connect::redeem_code('not-a-code', self::VERIFIER, self::CALLBACK));
    }

    /**
     * Expired codes, a disabled service and suspended users are refused.
     */
    public function test_redeem_code_expired_disabled_suspended(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $token] = $this->connected_teacher();
        $challenge = connect::challenge_for(self::VERIFIER);

        $code = connect::issue_code($user->id, $token->id, self::CALLBACK, $challenge);
        $DB->set_field('local_gradedrive_codes', 'timeexpires', time() - 1, ['userid' => $user->id]);
        $this->assertNull(connect::redeem_code($code, self::VERIFIER, self::CALLBACK));

        $code = connect::issue_code($user->id, $token->id, self::CALLBACK, $challenge);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->assertNull(connect::redeem_code($code, self::VERIFIER, self::CALLBACK));
        $DB->set_field('user', 'suspended', 0, ['id' => $user->id]);

        $code = connect::issue_code($user->id, $token->id, self::CALLBACK, $challenge);
        setup::disable();
        $this->assertNull(connect::redeem_code($code, self::VERIFIER, self::CALLBACK));
    }

    /**
     * Allow keeps the working token until GradeDrive claims the new one, which
     * expires after a year; the claim then retires the earlier token.
     */
    public function test_token_swapped_only_after_claim(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $working] = $this->connected_teacher();
        $challenge = connect::challenge_for(self::VERIFIER);

        // An Allow that is never completed leaves the working token alone.
        $abandoned = connect::issue_token($user);
        connect::issue_code($user->id, $abandoned->id, self::CALLBACK, $challenge);
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $working->id]));
        $this->assertGreaterThan(time() + 364 * DAYSECS, (int) $abandoned->validuntil);

        // The next Allow drops the unclaimed token and its code, still not the working one.
        $new = connect::issue_token($user);
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $abandoned->id]));
        $this->assertFalse($DB->record_exists('local_gradedrive_codes', ['tokenid' => $abandoned->id]));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $working->id]));

        // A failed claim changes nothing either.
        $code = connect::issue_code($user->id, $new->id, self::CALLBACK, $challenge);
        $this->assertNull(connect::redeem_code($code, str_repeat('b', 43), self::CALLBACK));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $working->id]));

        // The claim swaps them.
        $code = connect::issue_code($user->id, $new->id, self::CALLBACK, $challenge);
        [$claimed] = connect::redeem_code($code, self::VERIFIER, self::CALLBACK);
        $this->assertEquals($new->id, $claimed->id);
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $working->id]), 'The earlier token stops working');
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $new->id]));
    }

    /**
     * An expired code takes its unclaimed token with it; a claimed token stays.
     */
    public function test_purge_expired_drops_unclaimed_tokens(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $working] = $this->connected_teacher();
        $new = connect::issue_token($user);
        connect::issue_code($user->id, $new->id, self::CALLBACK, connect::challenge_for(self::VERIFIER));
        $DB->set_field('local_gradedrive_codes', 'timeexpires', time() - 1, ['userid' => $user->id]);

        connect::purge_expired();
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $new->id]));
        $this->assertFalse($DB->record_exists('local_gradedrive_codes', ['userid' => $user->id]));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $working->id]));
    }

    /**
     * Nobody can connect during "Log in as", not even as a teacher who could otherwise.
     */
    public function test_refused_during_log_in_as(): void {
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        setup::enable();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $this->assertNull(connect::refusal_for_current_user());
        $this->setUser($student);
        $this->assertSame('notateacher', connect::refusal_for_current_user());

        $this->setAdminUser();
        \core\session\manager::loginas($teacher->id, \context_system::instance());
        $this->assertTrue(\core\session\manager::is_loggedinas());
        $this->assertSame('connectloggedinas', connect::refusal_for_current_user());
    }

    /**
     * Site administrators and site-level managers are warned on the consent page; teachers are not.
     */
    public function test_has_site_wide_reach(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $manager = $generator->create_and_enrol($course, 'editingteacher');
        $managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerrole, $manager->id, \context_system::instance()->id);
        $categorymanager = $generator->create_and_enrol($course, 'editingteacher');
        role_assign($managerrole, $categorymanager->id, \context_coursecat::instance($course->category)->id);

        $this->assertTrue(connect::has_site_wide_reach(get_admin()->id));
        $this->assertTrue(connect::has_site_wide_reach($manager->id));
        $this->assertFalse(connect::has_site_wide_reach($teacher->id));
        $this->assertFalse(connect::has_site_wide_reach($categorymanager->id), 'Reach over one category is not the whole site');
    }
}
