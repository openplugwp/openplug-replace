# OPReplace

**Find a text or an address everywhere on the site and replace it. You see each change before, and you can undo it.**

A new phone number, a new address, the name of a product: write what to find and what takes its place. The search changes nothing. Then you see every spot, with before and after, and take the tick away from what must stay.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![What a search has found, with before and after](.github/screenshot.png)

## What it does

- Looks in pages, posts, menus, custom fields, page builders, categories, widgets and settings. If you want, also in comments, profiles and the tables of other plugins.
- Shows each spot with the words around, and a tick to leave it out.
- **Undo**: the old values are kept for 30 days, or as long as you like. What somebody has changed since the replacement stays as it is.
- Knows how WordPress keeps its lists: those of PHP, where each text has its length, JSON and the settings of the blocks. Only the texts change, never the names of the fields.
- Finds a text also where it is written with the signs of HTML or with the slashes of a script.
- Whole words, capital letters, regular expressions.
- Works some seconds at a time, goes on if you close the page, and can be stopped.
- Each new value is read again after it is written. If the database has cut it, the old one goes back.

## Install

Clone the repository into the plugins folder of your site, then activate OPReplace from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-replace.git wp-content/plugins/openplug-replace
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-replace` and copy it to `wp-content/plugins`.

## First steps

1. Open **OpenPlugWP → Replace** and write what to find and what takes its place.
2. Look at what was found. Take the tick away from what must stay.
3. Click **Replace**, then open a page or two of the site.

## Your data

- One option for the settings, one for the list of what was replaced, one for the work in progress.
- One table with the spots found and, once replaced, what was there before. Searches are forgotten after a day, old values after the time you choose.
- For its work it contacts no other server.
- Deleting the plugin removes all this. What was replaced stays so, and can no longer be undone.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- The address of the site: change it in Settings, General, when the new one is ready. To move a whole site to another address, use a tool made for that.
- Logins, passwords, emails and permissions of the users; which plugins and theme are on.
- Addresses of pages and names of files: links to them would stop working.
- Files on the server, revisions, and what WordPress makes again by itself.
- Texts that a plugin keeps in a code of its own, such as base64.
- Lists that are already damaged: they are shown with the reason, and not changed.
- Tables without a primary key.
- On a network, it takes who runs the network, and it works on one site at a time.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-replace/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `openplug_replace_places` filters where a text can be looked for.
- `openplug_replaced` fires when a replacement, or its undo, has ended.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/suite.php`, `includes/actions.php`, `includes/settings.php`, `includes/settings.css`, `includes/settings.js`, `includes/leave.php`, `includes/progress.js` and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)
