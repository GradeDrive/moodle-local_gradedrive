# Security policy

Please report security problems in GradeDrive for Moodle (`local_gradedrive`)
privately, never in a public issue or pull request.

## How to report

- Use GitHub's **Report a vulnerability** button on this repository's
  Security tab (private vulnerability reporting), or
- email **hello@gradedrive.com** with "Security" in the subject.

Please include the plugin version (Site administration > Plugins > Plugins
overview), your Moodle version, and the steps to reproduce. We will
acknowledge your report within 3 working days, keep you updated, and credit
you in the release notes if you would like.

## Supported versions

Security fixes go into the latest release. Please upgrade to it before
reporting, and check `CHANGES.md` for fixes already made.

## Scope and testing

This policy covers the plugin's code in this repository. Problems in the
GradeDrive service itself (gradedrive.com) are also welcome at the same
address.

When you look for problems, please:

- test the plugin on your own Moodle site, and GradeDrive only with your own
  account;
- don't test against schools' Moodle sites or other people's accounts, and
  don't access, change or keep anyone else's data (stop and tell us if you
  come across any);
- don't run automated scanners or load tests against gradedrive.com, and
  don't try social engineering or anything that disrupts the service;
- give us a reasonable time to fix a problem before you talk about it
  publicly.

We won't take legal action against research that follows these rules in
good faith.
