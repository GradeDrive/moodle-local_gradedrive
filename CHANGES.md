# Changes

## 0.7.0 (2026120600)

After upgrading, a site administrator must click "Register with GradeDrive"
once, on Site administration > Plugins > Local plugins > GradeDrive > Setup,
before teachers can connect. Teachers who are already connected keep working
meanwhile.

- Client check at `token.php`: "Enable GradeDrive" now also registers the
  site with GradeDrive, which gives GradeDrive's server a per-site secret
  (Moodle keeps only its hash). Once registered, `token.php` refuses a code
  exchange without that secret (`401 invalid_client`), so a teacher can no
  longer run the exchange themselves and keep a year-long token outside
  GradeDrive. New `register.php` is the server-to-server end of the
  registration.
- Registration is required. Teachers can connect only once the site is
  registered: before that the consent page asks them to fetch their
  administrator, `token.php` refuses every exchange, and the setup
  page says "Almost ready" next to the "Register with GradeDrive" button.
  "Enable GradeDrive" registers, so a new site never sees this. A site
  upgraded from 0.6.0 needs that one click; teachers who are already
  connected keep working meanwhile.
- The consent page warns a site administrator, or anyone who can grade
  assignments across the whole site (such as a Manager at site level), that
  connecting gives GradeDrive that reach, and recommends a teacher account.
- A new scheduled task, every 15 minutes, disconnects teachers who can no
  longer connect: no `local/gradedrive:connect` in any course, or a
  suspended, deleted or "No login" account. Before, their token kept working
  for up to a year.
- Connection hardening (version 2026120500):
  - Connecting is refused during "Log in as", so a manager can't move a
    teacher's token into their own GradeDrive account.
  - Allow no longer deletes the teacher's working token. The old token is
    deleted only when GradeDrive's server claims the new one at
    `token.php`, and a token whose code expires unclaimed is deleted with it.
  - A wrong registration code no longer spends the site's one-time code, so
    junk posts to `register.php` can't stop an admin registering.
  - The "GradeDrive connection" role must hold only `webservice/rest:use`.
    Any other capability added to it is removed by Enable and by the
    scheduled task (every 15 minutes), and teachers can't connect until it
    has been.
- Maturity is BETA (was ALPHA).
- The README now says plainly that site administrators can connect, that
  this gives GradeDrive a token for the whole site, and recommends connecting
  with a teacher account.
- Backup and restore: an Assignment's GradeDrive mark scheme now goes with
  it when the Assignment is duplicated, backed up and restored, imported into
  another course or copied with its course. Before, the copy had no mark
  scheme and GradeDrive found none. Restore drops anything in the area that
  is not a PDF, as saving Assignment settings does.
- Launch sign-in: for a teacher who has connected GradeDrive, "Mark with
  GradeDrive" and the course's "GradeDrive" link now go through
  `local/gradedrive/launch.php`, which signs a 60-second, single-use launch
  token and posts it to GradeDrive, so the teacher is signed in to GradeDrive
  with no login screen. A new site setting, "Sign teachers in to GradeDrive
  from Moodle" (on by default), switches it off. Teachers who aren't connected
  yet get the plain link as before.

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
