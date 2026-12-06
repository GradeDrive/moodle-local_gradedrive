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
 * Tests for the signed launch into GradeDrive.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gradedrive\launch
 */
final class launch_test extends \advanced_testcase {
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
     * Splits a token and decodes its header and claims.
     *
     * @param string $token
     * @return array [header, claims, signed part, signature bytes]
     */
    private function decode(string $token): array {
        [$header, $payload, $signature] = explode('.', $token);
        $decode = fn(string $part) => base64_decode(strtr($part, '-_', '+/'));
        return [
            json_decode($decode($header), true),
            json_decode($decode($payload), true),
            $header . '.' . $payload,
            $decode($signature),
        ];
    }

    /**
     * A connected teacher gets a 60-second HS256 token for their own Moodle user
     * and this site, signed with the key derived from their web-service token.
     */
    public function test_create_token(): void {
        global $CFG;
        $this->resetAfterTest();
        [$user, $wstoken] = $this->connected_teacher();

        $token = launch::create_token($user, ['course' => 2, 'assign' => 1, 'cmid' => 5], 1796100000);

        [$header, $claims, $signed, $signature] = $this->decode($token);
        $this->assertSame(['alg' => 'HS256', 'typ' => 'JWT'], $header);
        $this->assertSame($CFG->wwwroot, $claims['iss']);
        $this->assertSame((string) $user->id, $claims['sub']);
        $this->assertSame('https://gradedrive.example', $claims['aud']);
        $this->assertSame(1796100000, $claims['iat']);
        $this->assertSame(1796100060, $claims['exp']);
        $this->assertSame(2, $claims['course']);
        $this->assertSame(1, $claims['assign']);
        $this->assertSame(5, $claims['cmid']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $claims['jti']);

        $key = hash_hmac('sha256', 'gradedrive-launch-v1', $wstoken->token, true);
        $this->assertTrue(hash_equals(hash_hmac('sha256', $signed, $key, true), $signature));
        // The web-service token itself never appears in the launch token.
        $this->assertStringNotContainsString($wstoken->token, $token);
    }

    /**
     * Every launch token has its own jti.
     */
    public function test_jti_is_unique(): void {
        $this->resetAfterTest();
        [$user] = $this->connected_teacher();
        $first = $this->decode(launch::create_token($user, ['course' => 2]))[1]['jti'];
        $second = $this->decode(launch::create_token($user, ['course' => 2]))[1]['jti'];
        $this->assertNotSame($first, $second);
    }

    /**
     * Connecting again issues a new web-service token, so older launch keys stop working.
     */
    public function test_reconnecting_changes_the_key(): void {
        $this->resetAfterTest();
        [$user, $old] = $this->connected_teacher();
        $new = connect::issue_token($user);
        $this->assertNotSame(launch::derive_key($old->token), launch::derive_key($new->token));
        $this->assertSame($new->token, launch::get_web_service_token((int) $user->id));
    }

    /**
     * No token when there is nothing the teacher may sign with.
     */
    public function test_no_token(): void {
        $this->resetAfterTest();
        [$user] = $this->connected_teacher();

        $stranger = $this->getDataGenerator()->create_user();
        $this->assertNull(launch::create_token($stranger, ['course' => 2]), 'Not connected');

        set_config('launchsignin', 0, 'local_gradedrive');
        $this->assertNull(launch::create_token($user, ['course' => 2]), 'Switched off by the admin');
        set_config('launchsignin', 1, 'local_gradedrive');
        $this->assertNotNull(launch::create_token($user, ['course' => 2]));

        setup::revoke_user((int) $user->id);
        $this->assertNull(launch::create_token($user, ['course' => 2]), 'Disconnected');
    }

    /**
     * An expired web-service token signs nothing.
     */
    public function test_expired_web_service_token(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $wstoken] = $this->connected_teacher();
        $DB->set_field('external_tokens', 'validuntil', time() - 1, ['id' => $wstoken->id]);
        $this->assertNull(launch::create_token($user, ['course' => 2]));
    }

    /**
     * Launch sign-in is on unless an admin switches it off.
     */
    public function test_is_enabled_by_default(): void {
        $this->resetAfterTest();
        unset_config('launchsignin', 'local_gradedrive');
        $this->assertTrue(launch::is_enabled());
        set_config('launchsignin', '0', 'local_gradedrive');
        $this->assertFalse(launch::is_enabled());
    }

    /**
     * No token for "Log in as", or for a request that isn't a top-level navigation.
     */
    public function test_may_sign(): void {
        $navigation = ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document'];
        $this->assertTrue(launch::may_sign(false, $navigation));
        $this->assertTrue(launch::may_sign(false, []), 'Browsers without Fetch Metadata');
        $this->assertFalse(launch::may_sign(true, $navigation), 'Log in as');
        $this->assertFalse(launch::may_sign(false, ['HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_SEC_FETCH_DEST' => 'empty']));
        $this->assertFalse(launch::may_sign(false, ['HTTP_SEC_FETCH_MODE' => 'same-origin', 'HTTP_SEC_FETCH_DEST' => 'empty']));
        $this->assertFalse(launch::may_sign(false, ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'iframe']));
    }

    /**
     * The audience is the GradeDrive origin, without any path.
     */
    public function test_gradedrive_origin(): void {
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://GradeDrive.example:8443/', 'local_gradedrive');
        $this->assertSame('https://gradedrive.example:8443', launch::get_gradedrive_origin());
        $this->assertSame('https://gradedrive.example:8443/integrations/moodle/launch', launch::get_endpoint());
        set_config('gradedriveurl', '', 'local_gradedrive');
        $this->assertSame('', launch::get_gradedrive_origin());
    }
}
