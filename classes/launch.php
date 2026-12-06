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

use stdClass;

/**
 * Signed launch into GradeDrive (sign-in with no login screen).
 *
 * When a connected teacher follows "Mark with GradeDrive" or the course's
 * "GradeDrive" link, launch.php asks this class for a short-lived token and
 * posts it to GradeDrive, which signs the teacher in.
 *
 * The token is an HS256 JWT. Its key is derived from the teacher's own
 * GradeDrive web-service token, which GradeDrive also holds:
 * HMAC-SHA256(key = web-service token, message = "gradedrive-launch-v1"). The
 * web-service token itself is never sent. Claims: iss (this site's wwwroot),
 * sub (the Moodle user id), aud (the GradeDrive origin), iat, exp (iat + 60 s),
 * jti (random, single-use at GradeDrive), and the course, assign and cmid ids.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class launch {
    /** @var string Separates the launch key from the web-service token's own use. */
    public const KEY_LABEL = 'gradedrive-launch-v1';

    /** @var int Seconds a launch token is valid for. */
    public const TTL = 60;

    /** @var string Path of GradeDrive's launch endpoint. */
    public const ENDPOINT = '/integrations/moodle/launch';

    /**
     * Whether the site lets teachers sign in to GradeDrive from Moodle links.
     * On unless an admin has switched it off.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        $value = get_config('local_gradedrive', 'launchsignin');
        return $value === false || $value === null || (string) $value !== '0';
    }

    /**
     * Whether this request may receive a launch token at all.
     *
     * Not while an admin or manager is using "Log in as": that must never
     * become a GradeDrive session as the teacher. And only for a top-level
     * navigation, when the browser says what the request is (Fetch Metadata):
     * script on the Moodle site fetching launch.php, or loading it in a
     * frame, gets no token to read.
     *
     * @param bool $loggedinas \core\session\manager::is_loggedinas()
     * @param array $server $_SERVER
     * @return bool
     */
    public static function may_sign(bool $loggedinas, array $server): bool {
        if ($loggedinas) {
            return false;
        }
        $mode = $server['HTTP_SEC_FETCH_MODE'] ?? null;
        $dest = $server['HTTP_SEC_FETCH_DEST'] ?? null;
        if ($mode !== null && $mode !== 'navigate') {
            return false;
        }
        if ($dest !== null && $dest !== 'document') {
            return false;
        }
        return true;
    }

    /**
     * The GradeDrive origin (scheme, host and port), or '' when no usable URL is set.
     *
     * @return string
     */
    public static function get_gradedrive_origin(): string {
        $url = setup::get_gradedrive_url();
        if ($url === '') {
            return '';
        }
        $parts = parse_url($url);
        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return $origin;
    }

    /**
     * Where launch.php posts the token.
     *
     * @return string
     */
    public static function get_endpoint(): string {
        return self::get_gradedrive_origin() . self::ENDPOINT;
    }

    /**
     * The teacher's current GradeDrive web-service token, or null when they
     * are not connected, the service is off or the token has expired.
     *
     * @param int $userid
     * @return string|null
     */
    public static function get_web_service_token(int $userid): ?string {
        global $DB;
        $service = setup::get_service();
        if (!$service || empty($service->enabled)) {
            return null;
        }
        $records = $DB->get_records(
            'external_tokens',
            ['userid' => $userid, 'externalserviceid' => $service->id, 'tokentype' => EXTERNAL_TOKEN_PERMANENT],
            'timecreated DESC, id DESC',
            'id, token, validuntil',
            0,
            1
        );
        $record = reset($records);
        if (!$record || (!empty($record->validuntil) && $record->validuntil < time())) {
            return null;
        }
        return $record->token;
    }

    /**
     * The signing key for a web-service token.
     *
     * @param string $wstoken
     * @return string raw bytes
     */
    public static function derive_key(string $wstoken): string {
        return hash_hmac('sha256', self::KEY_LABEL, $wstoken, true);
    }

    /**
     * A launch token for this teacher and link, or null when there is nothing
     * to sign with (launch sign-in off, no GradeDrive URL, or not connected).
     *
     * @param stdClass $user the teacher, normally $USER
     * @param array $link course, and for an Assignment also assign and cmid
     * @param int|null $now for tests
     * @return string|null
     */
    public static function create_token(stdClass $user, array $link, ?int $now = null): ?string {
        global $CFG;
        $audience = self::get_gradedrive_origin();
        if (!self::is_enabled() || $audience === '' || empty($user->id) || isguestuser($user)) {
            return null;
        }
        $wstoken = self::get_web_service_token((int) $user->id);
        if ($wstoken === null) {
            return null;
        }
        $now = $now ?? time();
        $claims = [
            'iss' => $CFG->wwwroot,
            'sub' => (string) $user->id,
            'aud' => $audience,
            'iat' => $now,
            'exp' => $now + self::TTL,
            'jti' => self::base64url(random_bytes(16)),
        ];
        foreach (['course', 'assign', 'cmid'] as $name) {
            if (!empty($link[$name])) {
                $claims[$name] = (int) $link[$name];
            }
        }
        return self::sign($claims, self::derive_key($wstoken));
    }

    /**
     * Encodes and signs claims as an HS256 JWT.
     *
     * @param array $claims
     * @param string $key raw bytes
     * @return string
     */
    public static function sign(array $claims, string $key): string {
        $header = self::base64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64url(json_encode($claims, JSON_UNESCAPED_SLASHES));
        $signature = self::base64url(hash_hmac('sha256', $header . '.' . $payload, $key, true));
        return $header . '.' . $payload . '.' . $signature;
    }

    /**
     * Base64url without padding.
     *
     * @param string $data
     * @return string
     */
    public static function base64url(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
