# Changes

## 0.6.0 (2026112800)

- The plugin follows Moodle's coding style, and has PHPUnit tests.
- If Moodle's `login/token.php` hands out a teacher's GradeDrive token (it
  does so for any enabled service when given the teacher's username and
  password), the plugin deletes the token at once and the teacher connects
  again. GradeDrive tokens are only meant to reach GradeDrive through the
  consent page.
- The connection role is renamed from `gradedriveconnection` to
  `local_gradedrive_connection`. The upgrade renames it in place, so
  connected teachers stay connected.
- A plain http GradeDrive URL (for development servers) is only accepted when
  `config.php` sets `$CFG->local_gradedrive_allowhttpdevhosts`.
- `token.php` reads its parameters from the POST body only, through Moodle's `data_submitted()`.
- The privacy declaration now covers every stored field of the one-time
  codes, the files the plugin uses, and the Moodle user ids and usernames
  GradeDrive receives.
- Strings use "assignment" in lower case, and the example GradeDrive URL is
  `https://gradedrive.com`.

## 0.5.0 (2026111300)

Marking guides and rubrics. `local_gradedrive_get_assignments` gains `gradingmethod` and `gradingformmodified`; new `local_gradedrive_get_grading_form` and `local_gradedrive_get_grading_fillings`; `local_gradedrive_save_feedback` gains `advancedgrading`, returns `grade` and `instancetimemodified`, and refuses saves Moodle would drop silently (including a locked or overridden gradebook grade with simple grading). No database changes; the upgrade adds the two functions to the service and keeps every token.

## 0.4.1

Adds `local_gradedrive_get_courses`, `_get_assignments` and `_get_course_files`, lean lists for content-heavy sites.

## 0.4.0

Adds `siteidentifier` to `local_gradedrive_get_plugin_info`.

## 0.3.0

Adds `local_gradedrive_save_feedback`; tokens expire after a year; `core_webservice_get_site_info` and `mod_assign_save_grade` left the service.
