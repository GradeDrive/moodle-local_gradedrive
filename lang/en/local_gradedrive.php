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

/**
 * English strings for local_gradedrive.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['advancedgradingnotactive'] = 'This assignment now uses simple direct grading in Moodle, so the marks per criterion that GradeDrive sent can\'t be used. Nothing was saved. Refresh the assignment in GradeDrive, then send again.';
$string['advancedgradingrequired'] = 'This assignment is graded with a {$a} in Moodle, so Moodle ignores a single grade. GradeDrive must send a mark for each criterion. Nothing was saved. Refresh the assignment in GradeDrive, then send again.';
$string['allow'] = 'Allow';
$string['allowediprange'] = 'Allowed IP addresses for GradeDrive';
$string['allowediprange_desc'] = 'Optional. GradeDrive tokens issued from now on only work from these addresses: IPv4 or IPv6 addresses or ranges (for example 203.0.113.0/24 or 203.0.113.10-20), separated by commas. Leave empty to allow any address. Ask GradeDrive for its current outgoing addresses before setting this. Tokens that already exist keep their old restriction until the teacher connects again.';
$string['allowediprange_invalid'] = '"{$a}" is not an IP address or range.';
$string['allowediprange_toolong'] = 'Too many addresses: the list must fit in 255 characters.';
$string['assignlink'] = 'Mark with GradeDrive';
$string['backtogradedrive'] = 'Back to GradeDrive';
$string['changeurl'] = 'Change the GradeDrive URL';
$string['check_rest'] = 'REST protocol enabled';
$string['check_rest_change'] = 'Adds REST to the enabled web service protocols. Other protocols are left as they are.';
$string['check_role'] = 'Connected teachers can use REST';
$string['check_role_change'] = 'Creates a role called "GradeDrive connection" that allows only webservice/rest:use. Each teacher gets it at site level when they click Allow, and loses it when GradeDrive is disabled. Tokens are issued for the whole site, and the Teacher roles only apply inside courses, so this is needed for a teacher\'s token to work. Students and other users get nothing. Any other capability added to this role is removed, because every connected teacher holds it site-wide.';
$string['check_service'] = 'GradeDrive service enabled';
$string['check_service_change'] = 'Enables the "GradeDrive" external service. It lists the only functions GradeDrive can call: course contents, assignment details, participants, submissions, submission status and grades, the mark scheme set in an assignment\'s GradeDrive settings, the marking guide or rubric an assignment is graded with and the marks saved on it, saving one student\'s grade (or marking guide or rubric marks) with feedback (GradeDrive\'s own function, which never reopens attempts or grades whole groups), plugin and connection info, and letting a teacher disconnect. File download and upload are allowed so GradeDrive can fetch handed-in work and attach feedback files.';
$string['check_url'] = 'GradeDrive URL set';
$string['check_url_change'] = 'Not changed here: set it in the GradeDrive settings. Until it is set, teachers cannot connect. Teachers can only connect from this address, and the course links point to it.';
$string['check_webservices'] = 'Web services enabled';
$string['check_webservices_change'] = 'Turns on "Enable web services" for the site. On its own this gives nobody access: a user also needs a token for a service.';
$string['checkchange'] = 'What "Enable GradeDrive" changes';
$string['checkitem'] = 'Item';
$string['checkstate'] = 'Current state';
$string['clientcheck'] = 'Client check';
$string['clientcheck_desc'] = 'Each time a teacher connects, GradeDrive\'s server proves itself to this site with a secret that only GradeDrive holds. Without it, a teacher could take their own connection out of GradeDrive and use it elsewhere for up to a year. "Enable GradeDrive" sets this up by taking you to GradeDrive and straight back. Teachers can connect only once this site is registered. Register again to replace the secret, or if GradeDrive asks you to.';
$string['clientcheckoff'] = 'Not registered yet. Teachers can\'t connect until this site is registered with GradeDrive. Teachers who are already connected keep working.';
$string['clientcheckon'] = 'On. Registered with GradeDrive on {$a}.';
$string['connectalready'] = 'You are already connected to GradeDrive. Allow replaces that connection with a new one, and the old one stops working.';
$string['connectcan_courses'] = 'See every course you can open in Moodle (not only the ones you teach), with its contents and files.';
$string['connectcan_grades'] = 'Save a grade, a feedback comment and feedback files for a student on an assignment you can grade (with a marking guide or rubric, the mark for each criterion), and set its marking workflow state. Where you are allowed to release grades, this includes releasing them, which shows the grade and feedback to the student. GradeDrive cannot reopen attempts, grade a whole group at once or change assignment settings.';
$string['connectcan_submissions'] = 'See the assignments you can grade, their mark schemes, marking guides and rubrics, the students taking part, their submissions and the files they hand in.';
$string['connectintro'] = 'GradeDrive ({$a}) is asking to connect to your Moodle account. If you allow it, GradeDrive can, as you:';
$string['connectlimits'] = 'GradeDrive can only see and change what you can already see and change in Moodle. The connection lasts a year, and ends sooner if you stop being a teacher on this site. You can disconnect from GradeDrive at any time, and your Moodle administrator can remove the connection too.';
$string['connectloggedinas'] = 'You can\'t connect GradeDrive while logged in as another user. The teacher needs to connect from their own Moodle account.';
$string['connectnotyou'] = 'Not you? Log out';
$string['connectsignedinas'] = 'You are signed in as {$a->fullname} ({$a->username}).';
$string['connectsitewide'] = 'This account can see every course on this Moodle site (it is a site administrator or manager). If you connect it, GradeDrive will be able to reach every course, every student\'s work and every grade on the site, not just your own classes. We recommend connecting with a teacher account that is enrolled only in the courses you mark.';
$string['connecttitle'] = 'Connect GradeDrive to Moodle';
$string['courselink'] = 'GradeDrive';
$string['disable'] = 'Disable GradeDrive';
$string['disableconfirm'] = 'Disable GradeDrive? Every teacher\'s connection is removed and they will need to connect again.';
$string['disabled'] = 'GradeDrive is disabled. The service is off, its tokens are deleted and the GradeDrive connection role was removed from everyone.';
$string['disableexplain'] = 'Disable turns off the GradeDrive service, deletes every GradeDrive token and removes the GradeDrive connection role from every teacher. It leaves web services and REST on, because other integrations may use them.';
$string['enable'] = 'Enable GradeDrive';
$string['enabled'] = 'GradeDrive is enabled. Teachers can now connect from GradeDrive.';
$string['enabledincomplete'] = 'Changes applied, but the GradeDrive URL still needs setting before teachers can connect.';
$string['gradedrive:connect'] = 'Connect to GradeDrive and see GradeDrive links';
$string['gradedriveurl'] = 'GradeDrive URL';
$string['gradedriveurl_desc'] = 'The address of GradeDrive: https://gradedrive.com. It must use https. Teachers can only connect from this address, and the course and assignment links point to it. Leave it empty to keep GradeDrive switched off.';
$string['gradedriveurl_invalid'] = 'Enter an https address without a query, fragment or user name, for example https://gradedrive.com.';
$string['gradelocked'] = 'Moodle won\'t change this student\'s grade because it is locked or overridden in the Moodle gradebook. Nothing was saved. Unlock the grade or remove the override in the gradebook, then send again.';
$string['gradenotrecorded'] = 'Moodle didn\'t record a grade from these {$a} marks. Nothing was saved. Check the {$a} in Moodle (its scores must add up to more than its lowest possible total), then send again.';
$string['gradingformchanged'] = 'The {$a} on this assignment was changed in Moodle after GradeDrive read it. Nothing was saved. Refresh the assignment in GradeDrive, check the marks against the changed {$a}, then send again.';
$string['invalid_criterionduplicate'] = '"{$a}" has more than one mark.';
$string['invalid_criterionmissing'] = 'there is no mark for "{$a}".';
$string['invalid_criterionunknown'] = 'criterion {$a} is not on it (it may have been deleted in Moodle).';
$string['invalid_levelmissing'] = 'no level is chosen for "{$a}".';
$string['invalid_levelunknown'] = 'the level chosen for "{$a}" is not one of its levels.';
$string['invalid_methodunsupported'] = 'GradeDrive can only fill in marking guides and rubrics.';
$string['invalid_scoremissing'] = '"{$a}" has no score.';
$string['invalid_scorerange'] = '"{$a->criterion}" has {$a->score}, but must be from 0 to {$a->max}.';
$string['invalid_totaltoohigh'] = 'the grade would be {$a->grade}, more than the maximum of {$a->max}.';
$string['invalidadvancedgrading'] = 'The marks GradeDrive sent don\'t fit the {$a->method} in Moodle: {$a->detail} Nothing was saved.';
$string['invalidredirecturi'] = 'This request did not come from the GradeDrive address set up on this Moodle site, so it was stopped. Ask your Moodle administrator to check the GradeDrive URL setting.';
$string['launchcontinue'] = 'Continue to GradeDrive';
$string['launchopening'] = 'Opening GradeDrive…';
$string['launchsignin'] = 'Sign teachers in to GradeDrive from Moodle';
$string['launchsignin_desc'] = 'When on, a teacher who has connected GradeDrive is signed in to GradeDrive when they follow "Mark with GradeDrive" or a course\'s "GradeDrive" link, with no GradeDrive sign-in page. Moodle signs a single-use link that lasts 60 seconds, with a key that only that teacher\'s GradeDrive connection holds, and GradeDrive checks with this site that the connection is still live. Anyone who can change this site\'s code or database could sign such a link, so turn this off if teachers should always sign in to GradeDrive themselves. GradeDrive asks for a fresh sign-in before billing, password changes or deleting the account.';
$string['launchtitle'] = 'Opening GradeDrive';
$string['linksdisabled'] = 'GradeDrive links are not set up on this site.';
$string['markscheme'] = 'Mark scheme';
$string['markscheme_help'] = 'The mark scheme GradeDrive marks this assignment against, as a PDF. Students can\'t see it. Only teachers who can grade this assignment, and GradeDrive acting for them, can open it.';
$string['markscheme_notpdf'] = 'The mark scheme must be a PDF file.';
$string['notateacher'] = 'Only teachers can connect GradeDrive. Your account is not a teacher in any course on this Moodle site.';
$string['notregistered'] = 'GradeDrive is not fully set up on this Moodle site yet. Ask your Moodle administrator to open Site administration > Plugins > Local plugins > GradeDrive and click "Register with GradeDrive".';
$string['notsetup'] = 'GradeDrive is not set up on this Moodle site yet. Ask your Moodle administrator to open Site administration > Plugins > Local plugins > GradeDrive and click "Enable GradeDrive".';
$string['pluginname'] = 'GradeDrive';
$string['privacy:metadata:codes'] = 'One-time codes created when a teacher allows GradeDrive to connect. Each code expires after 5 minutes and is deleted when used.';
$string['privacy:metadata:codes:codechallenge'] = 'The PKCE challenge GradeDrive sent, which the code is bound to.';
$string['privacy:metadata:codes:redirecturi'] = 'The GradeDrive address the code was issued for.';
$string['privacy:metadata:codes:timecreated'] = 'When the code was created.';
$string['privacy:metadata:codes:timeexpires'] = 'When the code expires.';
$string['privacy:metadata:codes:tokenid'] = 'The teacher\'s GradeDrive web service token that the code hands over.';
$string['privacy:metadata:codes:userid'] = 'The teacher who allowed the connection.';
$string['privacy:metadata:core_files'] = 'Mark scheme PDFs are stored in each assignment\'s GradeDrive settings, and GradeDrive attaches feedback files to submissions.';
$string['privacy:metadata:core_role'] = 'Connected teachers are given the GradeDrive connection role at site level.';
$string['privacy:metadata:core_webservice'] = 'Each connected teacher has a web service token for the GradeDrive service.';
$string['privacy:metadata:gradedrive'] = 'GradeDrive reads course, roster and assignment data through the connected teacher\'s token, marks the work, and writes grades and feedback back.';
$string['privacy:metadata:gradedrive:courses'] = 'The courses the teacher can see and their contents.';
$string['privacy:metadata:gradedrive:email'] = 'Email addresses of the teacher and enrolled users, where the teacher can see them.';
$string['privacy:metadata:gradedrive:fullname'] = 'Full names of the teacher and enrolled users.';
$string['privacy:metadata:gradedrive:grades'] = 'Grades, marking guide and rubric marks, and feedback on assignment submissions.';
$string['privacy:metadata:gradedrive:submissions'] = 'Assignment submissions, including the files students hand in.';
$string['privacy:metadata:gradedrive:userid'] = 'Moodle user ids of the teacher and enrolled users.';
$string['privacy:metadata:gradedrive:username'] = 'The connected teacher\'s Moodle username.';
$string['register'] = 'Register with GradeDrive';
$string['registeragain'] = 'Register with GradeDrive again';
$string['registerdone'] = 'Registered with GradeDrive. The client check is on.';
$string['registerfailed'] = 'GradeDrive could not complete the registration. Try again, and contact GradeDrive if it keeps failing.';
$string['registernotready'] = 'Finish the setup above before registering with GradeDrive.';
$string['registeropening'] = 'Registering this site with GradeDrive…';
$string['registertitle'] = 'Registering with GradeDrive';
$string['roledescription'] = 'Created by the GradeDrive plugin. Allows only webservice/rest:use, so a teacher\'s GradeDrive token works. It is assigned at site level when a teacher connects GradeDrive and removed when GradeDrive is disabled. Do not add other capabilities: GradeDrive removes them again.';
$string['rolename'] = 'GradeDrive connection';
$string['settings'] = 'Settings';
$string['setup'] = 'Setup';
$string['setupintro'] = 'GradeDrive needs the items below to be in place before teachers can connect. "Enable GradeDrive" applies all of them in one go and is safe to click again. Each teacher then connects their own account from GradeDrive and approves it on a Moodle page; GradeDrive never gets more access than that teacher has.';
$string['setuplink'] = 'To turn GradeDrive on for this site, open the <a href="{$a}">GradeDrive setup page</a>.';
$string['setupnotchanged'] = 'Nothing else changes: no other roles or capabilities, no other services or protocols, and no tokens are created until a teacher clicks Allow.';
$string['statedone'] = 'Done';
$string['statenotdone'] = 'Not done';
$string['statusnotready'] = 'GradeDrive is not ready: teachers cannot connect yet.';
$string['statusready'] = 'GradeDrive is ready. Connected teachers: {$a}.';
$string['statusregister'] = 'Almost ready. Click "Register with GradeDrive" below so teachers can connect.';
$string['taskrevokelapsed'] = 'Disconnect GradeDrive from teachers who can no longer connect';
$string['tokenname'] = 'GradeDrive';
$string['workflowlocked'] = 'Moodle won\'t change this student\'s marks because their marking workflow state is "{$a}". Nothing was saved. In Moodle, set their state back (for example to In review), then send again.';
