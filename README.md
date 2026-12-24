# Leo CRM

Leo CRM is the CRM that comes with [Leo](https://smartleo.ai), run by Smart Leo AI. It is
[Relaticle](https://github.com/relaticle/relaticle), an open source CRM, built from Relaticle's own
published image (version 3.14.1) with these changes:

- Leo CRM's name and logo in place of Relaticle's, in the interface, the icons and the emails
  (`brand/`, applied at build time by `brand/rebrand.sh`). Relaticle's copyright and licence notices
  are kept.
- The line in `robots.txt` that names Relaticle's own sitemap is removed (`brand/rebrand.sh`). The crawler
  rules are Relaticle's.
- The web server, PHP, the queue worker and the scheduler started together on one machine (`run.sh`).
- `house.php` and `provision.php`: a private endpoint that makes a business its workspace and an API
  key pinned to that workspace, through Relaticle's own actions.

`Dockerfile` builds the whole of it; with Relaticle's source at the tag it names, this repository is
the complete corresponding source of what runs.

Leo CRM is not made, sponsored or endorsed by Relaticle, Inc. Relaticle is a trademark of Relaticle, Inc.

## Licence

GNU Affero General Public License version 3 (`LICENSE`), with Relaticle's Integration Exception
(`INTEGRATION-EXCEPTION.md`), as Relaticle itself is licensed.
