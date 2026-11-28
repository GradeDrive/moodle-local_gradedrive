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
use stdClass;

/**
 * Site setup for GradeDrive: the checklist on setup.php, and Enable / Disable.
 *
 * Why a dedicated role: teacher tokens are issued in the system context (a
 * token tied to one course could not read the teacher's other courses), and
 * the REST server checks webservice/rest:use in the token's context. The
 * Teacher and Non-editing teacher roles are only assigned inside courses, so
 * allowing the capability on them has no effect at site level. Instead of
 * allowing it for every logged-in user (what enabling the Moodle app does),
 * Enable creates a "GradeDrive connection" role that holds only
 * webservice/rest:use, and connect.php assigns it at site level to each
 * teacher who connects. Disable removes those assignments again.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup {
    /** @var string Shortname of the external service defined in db/services.php. */
    public const SERVICE = 'local_gradedrive';
    /** @var string Shortname of the role that lets connected teachers use REST. */
    public const ROLE = 'local_gradedrive_connection';

    /** @var string The connection role's shortname before 0.6.0 (renamed on upgrade). */
    public const LEGACY_ROLE = 'gradedriveconnection';
    /** @var string Component that owns the role assignments, so they cannot be removed by hand. */
    public const COMPONENT = 'local_gradedrive';
    /** @var string The only capability the connection role holds. */
    public const CAPABILITY = 'webservice/rest:use';

    /**
     * The GradeDrive external service record.
     *
     * @return stdClass|null
     */
    public static function get_service(): ?stdClass {
        global $DB;
        return $DB->get_record('external_services', ['shortname' => self::SERVICE]) ?: null;
    }

    /**
     * The GradeDrive connection role record.
     *
     * @return stdClass|null
     */
    public static function get_role(): ?stdClass {
        global $DB;
        return $DB->get_record('role', ['shortname' => self::ROLE]) ?: null;
    }

    /**
     * The configured GradeDrive URL, without a trailing slash, or '' if it is not a usable URL.
     *
     * @return string
     */
    public static function get_gradedrive_url(): string {
        $url = trim((string) get_config('local_gradedrive', 'gradedriveurl'));
        return self::is_valid_base_url($url) ? rtrim($url, '/') : '';
    }

    /**
     * The optional IP restriction for new GradeDrive tokens, as Moodle stores it on a
     * token (comma-separated), or '' for none.
     *
     * @return string
     */
    public static function get_allowed_ip_range(): string {
        $value = (string) get_config('local_gradedrive', 'allowediprange');
        $entries = array_filter(array_map('trim', preg_split('/[\s,]+/', $value)), 'strlen');
        return implode(',', $entries);
    }

    /**
     * @var string[] Hosts that may use plain http, for developing GradeDrive itself. Only
     * accepted when config.php sets $CFG->local_gradedrive_allowhttpdevhosts = true.
     */
    public const HTTP_DEV_HOSTS = ['localhost', '127.0.0.1', 'host.docker.internal', 'gradedrive'];

    /**
     * Whether a string is a usable GradeDrive URL: absolute, https, without query,
     * fragment or credentials. Plain http is accepted only for HTTP_DEV_HOSTS, and
     * only on a development site that opts in through config.php.
     *
     * @param string $url
     * @return bool
     */
    public static function is_valid_base_url(string $url): bool {
        if ($url === '' || strlen($url) > 1000 || preg_match('/[\x00-\x20\x7f\\\\<>"\'\x60]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if (
            $parts === false || empty($parts['host'])
                || !preg_match('/^([a-z0-9-]+(\.[a-z0-9-]+)*\.?|\[[0-9a-f:.]+\])$/i', $parts['host'])
                || isset($parts['user']) || isset($parts['pass'])
                || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return false;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme === 'https') {
            return true;
        }
        return $scheme === 'http' && self::http_dev_hosts_allowed()
            && in_array(strtolower($parts['host']), self::HTTP_DEV_HOSTS, true);
    }

    /**
     * Whether this site's config.php allows plain http GradeDrive URLs on the
     * development hosts. Never set this on a live site.
     *
     * @return bool
     */
    public static function http_dev_hosts_allowed(): bool {
        global $CFG;
        return !empty($CFG->local_gradedrive_allowhttpdevhosts);
    }

    /**
     * Whether the connection role exists and allows webservice/rest:use at site level.
     *
     * @return bool
     */
    protected static function role_ready(): bool {
        global $DB;
        $role = self::get_role();
        return $role && $DB->record_exists('role_capabilities', [
            'roleid' => $role->id,
            'contextid' => context_system::instance()->id,
            'capability' => self::CAPABILITY,
            'permission' => CAP_ALLOW,
        ]);
    }

    /**
     * Whether REST is among the enabled web service protocols.
     *
     * @return bool
     */
    protected static function rest_enabled(): bool {
        global $CFG;
        $protocols = empty($CFG->webserviceprotocols) ? [] : explode(',', $CFG->webserviceprotocols);
        return in_array('rest', $protocols, true);
    }

    /**
     * The setup checklist, in display order.
     *
     * @return array key => (object) ['done' => bool, 'name' => string, 'change' => string]
     */
    public static function get_checklist(): array {
        global $CFG;
        $service = self::get_service();
        $items = [
            'webservices' => !empty($CFG->enablewebservices),
            'rest' => self::rest_enabled(),
            'service' => $service && !empty($service->enabled),
            'role' => self::role_ready(),
            'url' => self::get_gradedrive_url() !== '',
        ];
        $list = [];
        foreach ($items as $key => $done) {
            $list[$key] = (object) [
                'done' => $done,
                'name' => get_string('check_' . $key, 'local_gradedrive'),
                'change' => get_string('check_' . $key . '_change', 'local_gradedrive'),
            ];
        }
        return $list;
    }

    /**
     * Whether every checklist item is done, so teachers can connect.
     *
     * @return bool
     */
    public static function is_complete(): bool {
        foreach (self::get_checklist() as $item) {
            if (!$item->done) {
                return false;
            }
        }
        return true;
    }

    /**
     * Applies every checklist item that is not done yet. Safe to run again.
     *
     * The GradeDrive URL is not changed here: it is a plain admin setting.
     */
    public static function enable(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/accesslib.php');
        require_once($CFG->libdir . '/upgradelib.php');

        if (empty($CFG->enablewebservices)) {
            set_config('enablewebservices', 1);
            add_to_config_log('enablewebservices', '0', '1', null);
        }

        if (!self::rest_enabled()) {
            $old = (string) ($CFG->webserviceprotocols ?? '');
            $protocols = $old === '' ? [] : explode(',', $old);
            $protocols[] = 'rest';
            $new = implode(',', $protocols);
            set_config('webserviceprotocols', $new);
            add_to_config_log('webserviceprotocols', $old, $new, null);
        }

        $service = self::get_service();
        if (!$service) {
            // Someone deleted the service by hand: recreate it from db/services.php.
            external_update_descriptions('local_gradedrive');
            $service = self::get_service();
        }
        if (empty($service->enabled)) {
            $DB->set_field('external_services', 'enabled', 1, ['id' => $service->id]);
            $DB->set_field('external_services', 'timemodified', time(), ['id' => $service->id]);
        }

        $syscontext = context_system::instance();
        $role = self::get_role();
        if (!$role) {
            $roleid = create_role(
                get_string('rolename', 'local_gradedrive'),
                self::ROLE,
                get_string('roledescription', 'local_gradedrive')
            );
            set_role_contextlevels($roleid, [CONTEXT_SYSTEM]);
            $role = self::get_role();
        }
        assign_capability(self::CAPABILITY, CAP_ALLOW, $role->id, $syscontext->id, true);

        // Teachers who already hold a GradeDrive token keep working if the role was recreated.
        $userids = $DB->get_fieldset_select('external_tokens', 'DISTINCT userid', 'externalserviceid = ?', [$service->id]);
        foreach ($userids as $userid) {
            role_assign($role->id, $userid, $syscontext->id, self::COMPONENT);
        }
    }

    /**
     * Turns GradeDrive off: disables the service, deletes its tokens, removes the
     * connection role from everyone and drops pending codes.
     *
     * Also deletes the core_files user key of every user who held a GradeDrive
     * token. Plugin versions before 0.3.0 listed core_webservice_get_site_info,
     * which creates that key (a permanent file access key) and never removes it.
     * The Moodle app makes a new one the next time it asks for site info.
     *
     * Web services, the REST protocol and the role itself are left as they are,
     * because other integrations on the site may rely on them.
     */
    public static function disable(): void {
        global $DB;
        if ($service = self::get_service()) {
            $DB->set_field('external_services', 'enabled', 0, ['id' => $service->id]);
            $DB->set_field('external_services', 'timemodified', time(), ['id' => $service->id]);
            $userids = $DB->get_fieldset_select('external_tokens', 'DISTINCT userid', 'externalserviceid = ?', [$service->id]);
            $DB->delete_records('external_tokens', ['externalserviceid' => $service->id]);
            foreach ($userids as $userid) {
                delete_user_key('core_files', (int) $userid);
            }
        }
        if ($role = self::get_role()) {
            role_unassign_all([
                'roleid' => $role->id,
                'contextid' => context_system::instance()->id,
                'component' => self::COMPONENT,
            ]);
        }
        $DB->delete_records('local_gradedrive_codes');
    }

    /**
     * Gives a teacher the connection role at site level (idempotent).
     *
     * @param int $userid
     */
    public static function grant_connection_role(int $userid): void {
        $role = self::get_role();
        if ($role) {
            role_assign($role->id, $userid, context_system::instance()->id, self::COMPONENT);
        }
    }

    /**
     * Disconnects one user: deletes their GradeDrive tokens, removes their
     * connection role assignment, drops their pending codes, and deletes their
     * core_files user key (see disable()).
     *
     * @param int $userid
     * @return int number of tokens deleted
     */
    public static function revoke_user(int $userid): int {
        global $DB;
        $count = 0;
        if ($service = self::get_service()) {
            $conditions = ['userid' => $userid, 'externalserviceid' => $service->id];
            $count = $DB->count_records('external_tokens', $conditions);
            $DB->delete_records('external_tokens', $conditions);
        }
        if ($role = self::get_role()) {
            role_unassign_all([
                'roleid' => $role->id,
                'userid' => $userid,
                'contextid' => context_system::instance()->id,
                'component' => self::COMPONENT,
            ]);
        }
        $DB->delete_records('local_gradedrive_codes', ['userid' => $userid]);
        delete_user_key('core_files', $userid);
        return $count;
    }

    /**
     * Whether a user already holds a GradeDrive token.
     *
     * @param int $userid
     * @return bool
     */
    public static function user_is_connected(int $userid): bool {
        global $DB;
        $service = self::get_service();
        return $service && $DB->record_exists('external_tokens', ['userid' => $userid, 'externalserviceid' => $service->id]);
    }

    /**
     * Number of teachers holding a GradeDrive token.
     *
     * @return int
     */
    public static function count_connected_users(): int {
        global $DB;
        $service = self::get_service();
        if (!$service) {
            return 0;
        }
        return (int) $DB->count_records_sql(
            'SELECT COUNT(DISTINCT userid) FROM {external_tokens} WHERE externalserviceid = ?',
            [$service->id]
        );
    }
}
