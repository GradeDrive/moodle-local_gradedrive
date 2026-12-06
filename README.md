# GradeDrive for Moodle (`local_gradedrive`)

Connects Moodle's built-in Assignment activity to
[GradeDrive](https://gradedrive.com), an AI exam marking service for schools.
Teachers connect their own Moodle account to GradeDrive. GradeDrive then reads
their courses, class lists and assignment submissions, marks the work, and
writes grades, feedback comments and feedback files back to Moodle.

**GradeDrive is a separate, paid service.** The plugin does nothing on its own:
each teacher needs a GradeDrive account, and GradeDrive is where the marking
happens. The plugin only gives GradeDrive the access a teacher approves.

- **Requires:** Moodle 4.5 LTS to 5.3, with PostgreSQL or MySQL (the databases it is tested on).
- **Maturity:** BETA.
- **Support:** see [Support](#support).

## What it adds

- **Setup page** (Site administration > Plugins > Local plugins > GradeDrive >
  Setup, `/local/gradedrive/setup.php`): a checklist with the current state of
  everything GradeDrive needs, one "Enable GradeDrive" button that applies it
  and registers the site with GradeDrive for the client check (see
  [Security notes](#security-notes-for-administrators)), and "Disable
  GradeDrive".
- **Scheduled task** "Disconnect GradeDrive from teachers who can no longer
  connect" (`\local_gradedrive\task\revoke_lapsed_connections`, every 15
  minutes): see [Security notes](#security-notes-for-administrators).
- **Settings**: `local_gradedrive | gradedriveurl`, the GradeDrive address
  (empty by default, which keeps GradeDrive off; must be https, see
  [Development](#development) for the one exception), and `local_gradedrive |
  allowediprange`, an optional list of IP addresses or ranges that new
  GradeDrive tokens are restricted to.
- **Capability** `local/gradedrive:connect` (Teacher and Non-editing teacher
  by default): who can connect and who sees the GradeDrive links.
- **External service** "GradeDrive" (`local_gradedrive`) with only these
  functions: `core_course_get_contents`, `mod_assign_get_assignments`,
  `mod_assign_list_participants`, `mod_assign_get_submissions`,
  `mod_assign_get_grades`, `mod_assign_get_submission_status`, and the
  plugin's own `local_gradedrive_get_plugin_info` (plugin version, setup
  state, the token's user and site, and from 0.4.0 a SHA-256 hash of the
  site identifier, so GradeDrive recognises the site if its address
  changes), `local_gradedrive_get_mark_schemes`
  (the mark schemes below), from 0.4.1 `local_gradedrive_get_courses`,
  `local_gradedrive_get_assignments` and `local_gradedrive_get_course_files`
  (the courses the teacher can grade in, their Assignments with hand-in
  counts, and the PDFs in a course: the same lists as
  `mod_assign_get_assignments` and `core_course_get_contents` give
  GradeDrive, without descriptions and other content, so they stay small on
  a content-heavy site; from 0.5.0 each Assignment also says how Moodle
  grades it), from 0.5.0 `local_gradedrive_get_grading_form` and
  `local_gradedrive_get_grading_fillings` (an Assignment's marking guide or
  rubric as plain text, and the marks saved on it for some students; see
  "Marking guides and rubrics" below), `local_gradedrive_save_feedback` (one
  student's grade, feedback comment and feedback file, see below) and
  `local_gradedrive_revoke_token` (a teacher disconnects themselves: their
  token and connection role are removed).
  - `core_course_get_contents` and `mod_assign_get_assignments` stay for
    compatibility with earlier GradeDrive integrations.
  - Not listed on purpose: `core_webservice_get_site_info` creates a
    permanent `core_files` user key that outlives the token (Disconnect and
    Disable delete keys that earlier versions created),
    `mod_assign_save_grade` can reopen attempts and grade whole groups, and
    `core_grading_get_definitions` / `core_grading_get_gradingform_instances`
    hide drafts and some guides from, or refuse, non-editing teachers (the
    plugin's own functions read the same through the grading manager with
    `mod/assign:grade`).
  - File download is allowed because GradeDrive must fetch the files
    students hand in, the mark scheme and course files through
    `webservice/pluginfile.php`. Moodle checks the teacher's own access to
    each file, so this reaches every file in every course the teacher can
    open (not only the courses they teach). File upload is allowed so
    GradeDrive can put a feedback sheet in the teacher's draft area before
    attaching it with `local_gradedrive_save_feedback`.
- **Teacher connect** (`connect.php`, `token.php`): an authorisation code
  flow with PKCE (S256). The teacher signs in to Moodle as usual (SSO works),
  sees a consent page listing what GradeDrive can see and do, and clicks
  Allow. GradeDrive receives a token for that teacher only. Every Allow
  issues a new token that expires after 365 days (restricted to the allowed
  IP range when set); the teacher's earlier GradeDrive token keeps working
  until GradeDrive's server claims the new one, and is deleted then. Connect
  is refused during "Log in as". The
  consent page refuses to be framed (`X-Frame-Options: DENY`,
  `Content-Security-Policy: frame-ancestors 'none'`).
- **Saving feedback** (`local_gradedrive_save_feedback`): `assignmentid`,
  `userid`, `grade` (0 to the Assignment's maximum; points only),
  `feedbacktext` and `feedbackformat`, `feedbackfileitemid` (a draft from
  `webservice/upload.php`) and `workflowstate` (empty, `inreview`,
  `readyforreview`, `readyforrelease` or `released`). It always grades the
  latest attempt, never adds an attempt and never applies the grade to a
  whole group. It needs `mod/assign:grade` on the Assignment and the student
  must be a participant the teacher can see. `released` shows the grade and
  feedback to the student; Moodle only lets teachers with
  `mod/assign:releasegrades` set it, and the consent page says so. From
  0.5.0 it returns the grade Moodle recorded, and refuses (instead of Moodle
  silently keeping the old value) when the gradebook grade is locked or
  overridden (`gradelocked`) or the marking workflow state locks the marks
  (`workflowlocked`; a plain grade equal to the stored one is still
  accepted). A refused save changes nothing, feedback comment included.
- **Marking guides and rubrics** (0.5.0): Moodle ignores a plain grade when
  an Assignment uses a ready marking guide or rubric (and 0.4.1 then left
  the student "Not graded"). `local_gradedrive_save_feedback` takes the
  marks per criterion in `advancedgrading` (`formmodified` plus one entry
  per criterion: a score for a guide, a level for a rubric, and a plain text
  remark) and checks them first, because Moodle doesn't: every criterion
  exactly once, guide scores from 0 to the criterion's maximum, rubric levels
  of that criterion, and the form unchanged since GradeDrive read it.
  Errorcodes: `advancedgradingrequired`, `advancedgradingnotactive`,
  `gradingformchanged`, `invalidadvancedgrading` (the message names the
  criterion), `gradelocked`, `workflowlocked`, `gradenotrecorded`. Moodle
  works out the grade (guide: total / guide total x maximum grade; rubric:
  the same with the zero lock on, else scaled from the lowest total); a
  draft form means simple grading, as in Moodle. Rubric remarks are ignored
  when the rubric has remarks off. Reading the form and the marks needs only
  `mod/assign:grade`, so non-editing teachers can use GradeDrive too.
- **Mark scheme**: a "GradeDrive" section in Assignment settings with one
  PDF mark scheme. Students never see it; only people who can grade the
  Assignment (and GradeDrive acting for them) can open it. Anything that is
  not a PDF (by MIME type and content) is rejected on save, and the file is
  always sent as a download, never shown inline. The mark scheme goes with
  the Assignment when it is duplicated, backed up and restored, imported
  into another course or copied with its course (any backup that includes
  files). Nothing else GradeDrive keeps travels: connections are per
  teacher, and a copy is not linked to the original's GradeDrive assessment.
- **Links**: "GradeDrive" in the course navigation (under More) and "Mark
  with GradeDrive" in each Assignment's navigation, for users with the
  capability only.

## Install

Either upload the release ZIP (its top folder is `gradedrive/`) in Site
administration > Plugins > Install plugins, or copy this folder to
`local/gradedrive` in your Moodle code (`public/local/gradedrive` on Moodle
5.1 and later). Then visit Site administration > Notifications or run
`php admin/cli/upgrade.php`.

## Setup

1. Site administration > Plugins > Local plugins > GradeDrive > Settings: set
   the GradeDrive URL to `https://gradedrive.com`. Optionally restrict
   GradeDrive tokens to a list of IP addresses.
2. Site administration > Plugins > Local plugins > GradeDrive > Setup: read
   the checklist, click "Enable GradeDrive". Moodle then takes you to
   GradeDrive and straight back, to register the site for the client check
   (no GradeDrive account is needed). Teachers can connect only once the site
   is registered. If you upgraded from 0.6.0 or earlier, click "Register with
   GradeDrive" on the same page once; teachers who are already connected keep
   working meanwhile.

Each teacher then goes to GradeDrive > Integrations > Connect Moodle, enters
the Moodle address and clicks Allow on the Moodle consent page.

## What "Enable GradeDrive" changes on the site

Exactly these, each shown with its current state before you click:

| Item | Change |
| --- | --- |
| Web services | Turns on "Enable web services". On its own this gives nobody access. |
| REST protocol | Adds REST to the enabled protocols. Other protocols are untouched. |
| GradeDrive service | Enables the service above (installed disabled). |
| GradeDrive connection role | Creates a role `local_gradedrive_connection` that allows only `webservice/rest:use`, at system level. |
| GradeDrive URL | Not changed by the button; it is a normal setting. |
| Client check | Once the rest is done, registers the site with GradeDrive (below). |

Why a role: teacher tokens are issued in the system context (a token tied to
one course could not reach the teacher's other courses), and Moodle's REST
server checks `webservice/rest:use` in the token's context. The Teacher roles
are only assigned inside courses, so allowing the capability on them does
nothing. The usual workaround, allowing it for Authenticated user (which
turning on the Moodle app does), would give it to every student too. Instead
the plugin assigns the GradeDrive connection role at site level to each
teacher when they click Allow. The assignment is owned by the plugin, so it
cannot be removed by hand and is removed by Disable.

Note what the role grants: `webservice/rest:use` at site level means the
connected teacher may use the REST protocol with any web service token they
hold, not only the GradeDrive one (for example a token an administrator
created for them for another service). What each token can do is still
limited by its own service's function list and the teacher's capabilities.
Teachers who have not connected, and students, get nothing.

Config changes are written to the config changes report. Nothing else
changes: no other roles or capabilities, no other services or protocols, and
no tokens exist until a teacher clicks Allow.

**Disable GradeDrive** turns the service off, deletes every GradeDrive token,
removes the connection role from every teacher and drops pending codes. It
also deletes the `core_files` user key of each teacher who was connected
(earlier plugin versions created these through site info; the Moodle app
makes a new one when it needs it). A teacher's own Disconnect does the same
for that teacher. It
leaves web services, REST and the (now unassigned) role in place, because
other integrations may rely on them.

**Uninstall** removes the service, its tokens, the codes table and the role.

## Security notes for administrators

- Each teacher's token works only with the GradeDrive service's functions,
  and only with that teacher's own permissions. It expires after a year, or
  earlier when the teacher disconnects, loses access (below) or you disable
  GradeDrive.
- **Client check.** A GradeDrive token is issued when a signed-in teacher
  clicks Allow on the consent page (`connect.php`), to whoever then completes
  the PKCE exchange at `token.php`. Once the site is registered with
  GradeDrive, `token.php` also requires a per-site secret that only
  GradeDrive's server holds, so a teacher can't complete the exchange
  themselves and keep a token outside GradeDrive.
  - Registering: "Enable GradeDrive" (or "Register with GradeDrive") posts a
    one-time code (5 minutes) from your browser to GradeDrive, and
    GradeDrive's server swaps it for a new secret at `register.php`. Moodle
    keeps only the secret's SHA-256 hash; nobody can read the secret back
    from Moodle. Registering again replaces it.
  - Registration is required: until the site is registered, teachers can't
    connect (the consent page asks them to fetch you) and `token.php` refuses
    every exchange. Teachers who connected before keep working.
  - The allowed IP addresses setting adds a second lock, if GradeDrive can
    give you fixed outgoing addresses.
- **Losing access ends the connection.** A scheduled task runs every 15
  minutes and disconnects (deletes the GradeDrive token and removes the
  connection role of) every connected user who no longer has
  `local/gradedrive:connect` in any course, or whose account is suspended,
  deleted or set to "No login". It needs Moodle's cron to be running.
- If Moodle's own `login/token.php` is asked for a GradeDrive token (it hands
  out a user's existing token for any enabled service when given their
  username and password), the plugin deletes that token at once and the
  teacher has to connect again. If that happens unexpectedly, the teacher's
  password may be known to someone else.
- **Site administrators can connect, and we recommend they don't.** A site
  administrator holds every capability, so if one connects, GradeDrive gets a
  token with the administrator's reach over the whole site: every course,
  every student's work and every grade, not only the classes they teach
  (still limited to the GradeDrive service's functions). Connect with a
  teacher account that is enrolled only where you mark. The same applies to
  any account that can grade assignments across the whole site, such as a
  Manager at site level. The consent page warns such accounts before they
  click Allow.
- Report security problems privately: see `SECURITY.md` in the source
  repository, or email hello@gradedrive.com.

## Development

`local_gradedrive` accepts only an https GradeDrive URL. To point a
development Moodle at a GradeDrive development server over plain http, add
`$CFG->local_gradedrive_allowhttpdevhosts = true;` to its `config.php`. This
allows `localhost`, `127.0.0.1`, `host.docker.internal` and `gradedrive`.
Never set it on a live site.

PHPUnit tests are in `tests/`. Run them with Moodle's PHPUnit set-up or
[moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/).

## Data and privacy

The plugin stores only one-time codes (SHA-256 hashed, 5 minutes, deleted on
first use) and, once the site is registered, the SHA-256 hash of the client
secret and when it was made. Tokens and role assignments are core records. The privacy
provider declares GradeDrive as an external location receiving names,
emails, course contents, submissions and grades that the connected teacher can
access.

## Support

- **Questions and bugs:** open an issue in the plugin's GitHub repository, or
  email hello@gradedrive.com.
- **Your GradeDrive account or marking results:** email hello@gradedrive.com.
- **Security problems:** report them privately (see `SECURITY.md`), never in
  a public issue.

## Contributing

The plugin is developed by Grade Drive Ltd in a private repository and
published to its public repository on each release. Issues and pull requests
are welcome there; we apply accepted changes in our own repository, so a pull
request is closed rather than merged, and the next release includes the
change with credit to you.

## Licence and trademarks

Copyright 2026 Grade Drive Ltd. This plugin is free software under the GNU
General Public License, version 3 or later (see `LICENSE`), like Moodle.

"GradeDrive" and the GradeDrive logo are trademarks of Grade Drive Ltd. The
GPL covers this plugin's code; it does not grant any right to use the
GradeDrive name or logo, for example for a modified version (GPL version 3,
section 7(e)). The GradeDrive service is separate software and is not covered
by this licence.
