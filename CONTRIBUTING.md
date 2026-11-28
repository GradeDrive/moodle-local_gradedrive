# Contributing

Thank you for helping improve GradeDrive for Moodle.

## How this repository works

Grade Drive Ltd develops the plugin in a private repository, together with
the GradeDrive service it talks to. Each release is published here
automatically: the plugin's files, a tag and a GitHub release with the ZIP.
This repository is a read-only copy of the code, so we don't merge pull
requests here directly.

## Issues

Issues are welcome: bugs, feature requests and questions. Use the issue
templates. Report security problems privately instead (see `SECURITY.md`).

## Pull requests

You are welcome to open a pull request to show a fix or an improvement. If we
accept it, we apply the change in our own repository, close your pull request
with a link to the release that includes it, and credit you in `CHANGES.md`.

By opening a pull request you agree that Grade Drive Ltd may use your change
in the plugin under the GNU GPL v3 or later, and that you have the right to
offer it (for example, it is your own work).

## Coding standards

The plugin follows Moodle's coding style and is checked with
[moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) (PHP lint,
code style, PHPDoc, upgrade savepoints and PHPUnit) on PostgreSQL and MySQL.
Pull requests run the same checks here.
