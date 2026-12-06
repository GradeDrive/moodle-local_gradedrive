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
 * Tests for the client check at token.php: registration codes and the per-site secret.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gradedrive\client_check
 * @covers     \local_gradedrive\setup
 */
final class client_check_test extends \advanced_testcase {
    /**
     * Before registration nothing passes, so teachers can't connect until the site registers.
     */
    public function test_required_before_registration(): void {
        $this->resetAfterTest();
        $this->assertFalse(client_check::is_registered());
        $this->assertSame(0, client_check::registered_time());
        $this->assertFalse(client_check::verify(null));
        $this->assertFalse(client_check::verify(''));
        $this->assertFalse(client_check::verify('anything'));

        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        setup::enable();
        $this->assertTrue(setup::is_complete(), 'The checklist is done');
        $this->assertFalse(setup::teachers_can_connect(), 'but teachers wait for registration');
        client_check::redeem_registration_code(client_check::create_registration_code());
        $this->assertTrue(setup::teachers_can_connect());
    }

    /**
     * A registration code gives a secret once; afterwards only that secret passes.
     */
    public function test_registration_and_verify(): void {
        $this->resetAfterTest();
        $code = client_check::create_registration_code();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $code);
        $this->assertNotSame($code, get_config('local_gradedrive', 'registrationcodehash'), 'Only the hash is stored');

        $secret = client_check::redeem_registration_code($code);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $secret);
        $this->assertTrue(client_check::is_registered());
        $this->assertGreaterThan(0, client_check::registered_time());
        $this->assertSame(hash('sha256', $secret), get_config('local_gradedrive', 'clientsecrethash'));

        $this->assertTrue(client_check::verify($secret));
        $this->assertFalse(client_check::verify(null));
        $this->assertFalse(client_check::verify(''));
        $this->assertFalse(client_check::verify(['array']));
        $this->assertFalse(client_check::verify($secret . 'x'));
        $this->assertFalse(client_check::verify(hash('sha256', $secret)), 'The stored hash is not the secret');

        $this->assertNull(client_check::redeem_registration_code($code), 'A code works once');
        $this->assertTrue(client_check::verify($secret), 'A spent code changes nothing');
    }

    /**
     * Registering again replaces the secret; a wrong or expired code changes nothing.
     * A wrong code does not spend the right one; an expired code is spent.
     */
    public function test_registration_refusals_and_rotation(): void {
        $this->resetAfterTest();
        $first = client_check::redeem_registration_code(client_check::create_registration_code());

        $code = client_check::create_registration_code();
        $this->assertNull(client_check::redeem_registration_code($code . 'x'));
        $this->assertNull(client_check::redeem_registration_code('junk'));
        $this->assertTrue(client_check::verify($first), 'A wrong code changes nothing');
        $this->assertNotEmpty(get_config('local_gradedrive', 'registrationcodehash'), 'A wrong code does not spend the code');
        $kept = client_check::redeem_registration_code($code);
        $this->assertNotNull($kept, 'The right code still works after junk posts');
        $this->assertFalse(client_check::verify($first));
        $first = $kept;

        $code = client_check::create_registration_code();
        set_config('registrationcodeexpires', time() - 1, 'local_gradedrive');
        $this->assertNull(client_check::redeem_registration_code($code));
        $this->assertTrue(client_check::verify($first));
        $this->assertFalse(get_config('local_gradedrive', 'registrationcodehash'), 'An expired code is spent');

        $this->assertNull(client_check::redeem_registration_code('never-issued'));

        $older = client_check::create_registration_code();
        $newer = client_check::create_registration_code();
        $this->assertNull(client_check::redeem_registration_code($older), 'A new code replaces the earlier one');
        $second = client_check::redeem_registration_code($newer);
        $this->assertNotNull($second);
        $this->assertNotSame($first, $second);
        $this->assertFalse(client_check::verify($first), 'The old secret stops working');
        $this->assertTrue(client_check::verify($second));
    }

    /**
     * The registration endpoint sits under the GradeDrive URL, and Disable keeps the registration.
     */
    public function test_endpoint_and_disable(): void {
        $this->resetAfterTest();
        $this->assertSame('', client_check::get_endpoint());
        set_config('gradedriveurl', 'https://gradedrive.example/', 'local_gradedrive');
        $this->assertSame('https://gradedrive.example/integrations/moodle/register', client_check::get_endpoint());

        setup::enable();
        $secret = client_check::redeem_registration_code(client_check::create_registration_code());
        setup::disable();
        $this->assertTrue(client_check::is_registered(), 'Disable keeps the client check');
        $this->assertTrue(client_check::verify($secret));
    }
}
