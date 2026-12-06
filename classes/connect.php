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

use context_system;
use core_user;
use stdClass;

/**
 * Teacher connect: authorisation code with PKCE (S256), as used by connect.php and token.php.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connect {
    /** @var int Lifetime of a one-time code in seconds. */
    public const CODE_TTL = 300;

    /** @var string GradeDrive's connect callback, under the GradeDrive URL's path. */
    public const CALLBACK_PATH = '/api/v1/integrations/moodle/callback';

    /**
     * Whether redirect_uri belongs to the configured GradeDrive URL.
     *
     * Compares scheme, host and port exactly, so "https://gradedrive.com.evil.test"
     * or "https://gradedrive.com:4430" do not pass a naive prefix check, and requires
     * GradeDrive's callback path with no query. Any other GradeDrive page could
     * leak the code (page analytics, logs) to someone who chose the challenge.
     *
     * @param string $uri
     * @return bool
     */
    public static function is_allowed_redirect_uri(string $uri): bool {
        $base = setup::get_gradedrive_url();
        if ($base === '' || $uri === '' || strlen($uri) > 2000 || preg_match('/[\x00-\x20\x7f\\\\]/', $uri)) {
            return false;
        }
        $b = parse_url($base);
        $u = parse_url($uri);
        if ($u === false || empty($u['scheme']) || empty($u['host'])) {
            return false;
        }
        if (isset($u['user']) || isset($u['pass']) || isset($u['fragment'])) {
            return false;
        }
        $defaultport = fn(array $p) => $p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80);
        if (
            strtolower($u['scheme']) !== strtolower($b['scheme'])
                || strtolower($u['host']) !== strtolower($b['host'])
                || $defaultport($u) !== $defaultport($b)
        ) {
            return false;
        }
        $path = $u['path'] ?? '/';
        if (preg_match('#(^|/)\.{1,2}(/|$)#', $path) || stripos($path, '%2e') !== false || stripos($path, '%2f') !== false) {
            return false;
        }
        $basepath = rtrim($b['path'] ?? '', '/');
        return !isset($u['query']) && $path === $basepath . self::CALLBACK_PATH;
    }

    /**
     * Whether a PKCE S256 code_challenge is well formed (base64url of 32 bytes, no padding).
     *
     * @param string $challenge
     * @return bool
     */
    public static function is_valid_challenge(string $challenge): bool {
        return (bool) preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge);
    }

    /**
     * Whether a PKCE code_verifier is well formed (RFC 7636 section 4.1).
     *
     * @param string $verifier
     * @return bool
     */
    public static function is_valid_verifier(string $verifier): bool {
        return (bool) preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier);
    }

    /**
     * The S256 challenge for a verifier.
     *
     * @param string $verifier
     * @return string
     */
    public static function challenge_for(string $verifier): string {
        return self::base64url(hash('sha256', $verifier, true));
    }

    /**
     * Unpadded base64url.
     *
     * @param string $bytes
     * @return string
     */
    protected static function base64url(string $bytes): string {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * Whether the user holds local/gradedrive:connect in at least one course.
     *
     * @param int $userid
     * @return bool
     */
    public static function user_can_connect(int $userid): bool {
        if (isguestuser($userid)) {
            return false;
        }
        $courses = get_user_capability_course('local/gradedrive:connect', $userid, true, '', '', 1);
        return !empty($courses);
    }

    /**
     * Whether a connection made by this user would reach the whole site: a site
     * administrator, or someone who can grade assignments everywhere (such as a
     * Manager at site level). Their token would carry that reach into GradeDrive,
     * so the consent page warns them and suggests a teacher account instead.
     *
     * @param int $userid
     * @return bool
     */
    public static function has_site_wide_reach(int $userid): bool {
        return is_siteadmin($userid)
            || has_capability('mod/assign:grade', \context_system::instance(), $userid);
    }

    /**
     * Why the logged-in user may not connect, as a language string key, or null when they may.
     *
     * During "Log in as" the person at the keyboard is not the teacher, so a
     * connection made then would hand the teacher's access to someone else's
     * GradeDrive account: the teacher connects from their own login.
     *
     * @return string|null
     */
    public static function refusal_for_current_user(): ?string {
        global $USER;
        if (\core\session\manager::is_loggedinas()) {
            return 'connectloggedinas';
        }
        if (isguestuser() || !self::user_can_connect($USER->id)) {
            return 'notateacher';
        }
        return null;
    }

    /** @var int Lifetime of a GradeDrive token in seconds (365 days). Teachers connect again after it. */
    public const TOKEN_TTL = 365 * DAYSECS;

    /**
     * Issues a new GradeDrive token for the user, to be claimed with a one-time code.
     *
     * The user's working token is left alone until GradeDrive's server claims the
     * new one (redeem_code), so an Allow that is never completed (closed tab, a
     * failed callback, a forged request) cannot cut off a connection that works.
     * Earlier tokens that were never claimed are deleted with their codes. The
     * new token expires after TOKEN_TTL and is restricted to the admin's allowed
     * IP range when one is set.
     *
     * @param stdClass $user
     * @return stdClass external_tokens record
     */
    public static function issue_token(stdClass $user): stdClass {
        global $DB;
        $service = setup::get_service();
        self::delete_unclaimed($user->id);

        $value = \core_external\util::generate_token(
            EXTERNAL_TOKEN_PERMANENT,
            $service,
            $user->id,
            context_system::instance(),
            time() + self::TOKEN_TTL,
            setup::get_allowed_ip_range(),
            get_string('tokenname', 'local_gradedrive')
        );
        $token = $DB->get_record('external_tokens', ['token' => $value], '*', MUST_EXIST);

        $snapshot = clone $token;
        $snapshot->privatetoken = null;
        $event = \core\event\webservice_token_created::create([
            'objectid' => $token->id,
            'relateduserid' => $user->id,
            'other' => ['auto' => true],
        ]);
        $event->add_record_snapshot('external_tokens', $snapshot);
        $event->trigger();

        return $token;
    }

    /**
     * Deletes the user's pending codes and the unclaimed tokens they point to.
     *
     * @param int $userid
     */
    protected static function delete_unclaimed(int $userid): void {
        global $DB;
        $tokenids = $DB->get_fieldset_select('local_gradedrive_codes', 'tokenid', 'userid = ?', [$userid]);
        if ($tokenids) {
            $DB->delete_records_list('external_tokens', 'id', $tokenids);
        }
        $DB->delete_records('local_gradedrive_codes', ['userid' => $userid]);
    }

    /**
     * Stores a one-time code bound to the token, redirect_uri and challenge.
     *
     * @param int $userid
     * @param int $tokenid
     * @param string $redirecturi
     * @param string $challenge
     * @return string the code to hand to GradeDrive
     */
    public static function issue_code(int $userid, int $tokenid, string $redirecturi, string $challenge): string {
        global $DB;
        self::purge_expired();
        $code = self::base64url(random_bytes(32));
        $now = time();
        $DB->insert_record('local_gradedrive_codes', (object) [
            'codehash' => hash('sha256', $code),
            'userid' => $userid,
            'tokenid' => $tokenid,
            'redirecturi' => $redirecturi,
            'codechallenge' => $challenge,
            'timecreated' => $now,
            'timeexpires' => $now + self::CODE_TTL,
        ]);
        return $code;
    }

    /**
     * Redeems a code. The code is deleted on the first attempt, whether it succeeds or not.
     *
     * Reading and deleting the code happen under a lock on that code, so two
     * concurrent requests with the same code cannot both redeem it.
     *
     * @param string $code
     * @param string $verifier
     * @param string $redirecturi
     * @return array|null [token record, user record], or null for invalid_grant
     */
    public static function redeem_code(string $code, string $verifier, string $redirecturi): ?array {
        global $DB;
        self::purge_expired();
        $codehash = hash('sha256', $code);
        $lock = \core\lock\lock_config::get_lock_factory('local_gradedrive')->get_lock('code_' . $codehash, 5);
        if (!$lock) {
            return null;
        }
        try {
            $row = $DB->get_record('local_gradedrive_codes', ['codehash' => $codehash]);
            if ($row) {
                $DB->delete_records('local_gradedrive_codes', ['id' => $row->id]);
            }
        } finally {
            $lock->release();
        }
        if (!$row) {
            return null;
        }

        if (
            $row->timeexpires < time()
                || !hash_equals($row->redirecturi, $redirecturi)
                || !hash_equals($row->codechallenge, self::challenge_for($verifier))
        ) {
            return null;
        }
        $service = setup::get_service();
        $token = $DB->get_record('external_tokens', ['id' => $row->tokenid]);
        if (
            !$service || empty($service->enabled) || !$token || $token->externalserviceid != $service->id
                || $token->userid != $row->userid
        ) {
            return null;
        }
        $user = core_user::get_user($row->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return null;
        }
        // GradeDrive now holds the new token: the user's earlier GradeDrive tokens stop working.
        $DB->delete_records_select(
            'external_tokens',
            'userid = ? AND externalserviceid = ? AND id <> ?',
            [$user->id, $service->id, $token->id]
        );
        return [$token, $user];
    }

    /**
     * Deletes expired codes and the tokens they were issued for, which were never claimed.
     */
    public static function purge_expired(): void {
        global $DB;
        $now = time();
        $tokenids = $DB->get_fieldset_select('local_gradedrive_codes', 'tokenid', 'timeexpires < ?', [$now]);
        if ($tokenids) {
            $DB->delete_records_list('external_tokens', 'id', $tokenids);
        }
        $DB->delete_records_select('local_gradedrive_codes', 'timeexpires < ?', [$now]);
    }
}
