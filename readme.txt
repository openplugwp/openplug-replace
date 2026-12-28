=== OPReplace ===
Contributors: openplugwp
Tags: search and replace, find and replace, database, replace text, replace url
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find a text or an address everywhere on the site and replace it. You see each change before, and you can undo it.

== Description ==

A new phone number, a new address, the name of a product: write what to find and what takes its place. The search changes nothing. Then you see every spot, with before and after, and take the tick away from what must stay.

= What it does =

* Looks in pages, posts, menus, custom fields, page builders, categories, widgets and settings. If you want, also in comments, profiles and the tables of other plugins.
* Shows each spot with the words around, and a tick to leave it out.
* Undo: the old values are kept for 30 days, or as long as you like.
* Knows how WordPress keeps its lists, so that settings and page builders are not broken.
* Whole words, capital letters, regular expressions.
* Goes on if you close the page, and can be stopped.

= What it leaves out =

* The address of the site: change it in Settings, General, when the new one is ready.
* Logins, passwords, emails and permissions of the users; which plugins and theme are on.
* Addresses of pages, permalinks and names of files: links to them would stop working.
* The words with which WordPress, menus, custom fields and page builders say what something is: only what people read is changed.
* A word inside the address of a page or of a file of your site, or that is the name of a tag, of a shortcode, of a class or of an anchor, or part of an email address: with “2025” you change what people read, not the folder of the pictures. To change those too, write more than the word, such as `/2025/`, `logo.png` or `info@old.com`.
* Files on the server and revisions.
* Tables without a primary key.

= For developers =

* `openplug_replace_places` filters where a text can be looked for.
* `openplug_replaced` fires when a replacement, or its undo, has ended.

== Frequently Asked Questions ==

= Do I need a backup? =

Each replacement can be undone here. For a big change make one anyway: it covers everything else too.

= A text is on the site, but it is not found. Why? =

It may be in a file of the theme, in a picture, or written with other capital letters. Look also in the tables of plugins, under Advanced.

= Some spots say “Not changed”. Why? =

The reason is beside each: somebody changed it meanwhile, it was already damaged, or the new text is too long for that place.

= Who can use it? =

Administrators who may write HTML without limits, because it can write scripts too. On a network, only who runs it.

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.

= 1.0.0 =
* First public version.
