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
 * The client check at token.php: a per-site secret that only GradeDrive's server holds.
 *
 * Without it, a teacher could run the PKCE exchange themselves (choose their own
 * challenge, click Allow, read the code from the address bar and post it to
 * token.php) and keep a year-long token outside GradeDrive.
 *
 * Registration hands GradeDrive the secret through the site admin, who is trusted
 * with the whole site anyway:
 * 1. When the admin enables GradeDrive (or registers again), setup.php makes a
 *    one-time registration code and posts it, with the site's address, from the
 *    admin's browser to GradeDrive's /integrations/moodle/register.
 * 2. GradeDrive's server posts the code to register.php, which makes a new
 *    secret, keeps only its SHA-256, and answers with the secret once.
 * 3. From then on token.php requires that secret (client_secret) on every code
 *    exchange. A teacher never sees the code's answer, so cannot learn it.
 *
 * Registration is required: until the site has registered, token.php refuses
 * every code exchange and the consent page asks teachers to fetch their admin.
 * Registering is part of "Enable GradeDrive", or one click on the setup page
 * for a site that was enabled before registration existed. Teachers who are
 * already connected keep working meanwhile: their tokens don't use token.php.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_check {
    /** @var int Lifetime of a registration code in seconds. */
    public const CODE_TTL = 300;

    /** @var string GradeDrive's registration endpoint, under the GradeDrive URL's path. */
    public const REGISTER_PATH = '/integrations/moodle/register';

    /**
     * Makes a new one-time registration code, replacing any earlier one. Only the
     * code's SHA-256 is stored.
     *
     * @return string the code to post to GradeDrive
     */
    public static function create_registration_code(): string {
        $code = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        set_config('registrationcodehash', hash('sha256', $code), 'local_gradedrive');
        set_config('registrationcodeexpires', time() + self::CODE_TTL, 'local_gradedrive');
        return $code;
    }

    /**
     * Redeems a registration code: on success makes a new client secret (replacing
     * the old one), keeps its SHA-256 and returns the secret. The code is spent when
     * it is used or found expired. A wrong code leaves it alone, so posts of junk
     * codes cannot stop the admin registering; the code is 256 random bits and
     * lives five minutes, so it cannot be guessed.
     *
     * @param string $code
     * @return string|null the new secret, or null when the code is wrong, spent or expired
     */
    public static function redeem_registration_code(string $code): ?string {
        $lock = \core\lock\lock_config::get_lock_factory('local_gradedrive')->get_lock('registration', 5);
        if (!$lock) {
            return null;
        }
        try {
            $stored = (string) get_config('local_gradedrive', 'registrationcodehash');
            $expires = (int) get_config('local_gradedrive', 'registrationcodeexpires');
            if ($stored === '') {
                return null;
            }
            $expired = $expires < time();
            if (!$expired && !hash_equals($stored, hash('sha256', $code))) {
                return null;
            }
            unset_config('registrationcodehash', 'local_gradedrive');
            unset_config('registrationcodeexpires', 'local_gradedrive');
            if ($expired) {
                return null;
            }
            $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            set_config('clientsecrethash', hash('sha256', $secret), 'local_gradedrive');
            set_config('clientregistered', time(), 'local_gradedrive');
            return $secret;
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether this site has registered with GradeDrive, so teachers can connect.
     *
     * @return bool
     */
    public static function is_registered(): bool {
        return (string) get_config('local_gradedrive', 'clientsecrethash') !== '';
    }

    /**
     * When the site last registered with GradeDrive, or 0 if it never has.
     *
     * @return int
     */
    public static function registered_time(): int {
        return self::is_registered() ? (int) get_config('local_gradedrive', 'clientregistered') : 0;
    }

    /**
     * Whether a token request passes the client check: only with the registered
     * secret, so never before the site has registered.
     *
     * @param mixed $secret the client_secret the request sent, if any
     * @return bool
     */
    public static function verify($secret): bool {
        $stored = (string) get_config('local_gradedrive', 'clientsecrethash');
        if ($stored === '') {
            return false;
        }
        return is_string($secret) && $secret !== '' && strlen($secret) <= 200
            && hash_equals($stored, hash('sha256', $secret));
    }

    /**
     * Where setup.php posts the registration code, or '' when the GradeDrive URL is not set.
     *
     * @return string
     */
    public static function get_endpoint(): string {
        $base = setup::get_gradedrive_url();
        return $base === '' ? '' : $base . self::REGISTER_PATH;
    }
}
