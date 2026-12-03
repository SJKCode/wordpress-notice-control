# Notice Control

A WordPress plugin that hides admin notices from plugins and themes unless you allow them. Upgrade nags, sale banners and "please leave a review" boxes stop cluttering the dashboard.

Hidden notices aren't thrown away. The text of every one is kept on the settings page for 30 days, so if a real warning gets hidden (a failed backup, say) you can still find it.

![The Notice Control settings page](docs/settings-screenshot.png)

## What it does

- Lists every plugin, must-use plugin and theme on the site, each with a **Show** tickbox. Untick one and its notices stop appearing.
- Always shows WordPress's own notices: core updates, maintenance mode, recovery mode and the rest.
- Hides notices from newly installed plugins by default and marks them **New** on the settings page, so you can decide what to do with them. You can switch this default round.
- Keeps the text of every hidden notice for 30 days.
- Adds a line to the dashboard footer saying how many notices were hidden on that page, with a link to review them.
- Can hide notices for everyone, or for everyone except administrators. The second option suits client sites.
- Can be locked from `wp-config.php` so nobody can change it from the dashboard.

## Installing

1. Download the zip.
2. In WordPress, go to **Plugins → Add Plugin → Upload Plugin** (the menu item is called Add New Plugin in older versions), choose the zip and click **Install Now**.
3. Activate it.
4. Go to **Settings → Notice Control**.

You can also clone this repository into `wp-content/plugins/`.

On your first visit every source is marked **New** and unticked, so plugin and theme notices are already hidden. Tick the ones you want to keep seeing (your backup and security plugins, for example) and click **Save Changes**.

## Using it

### Sources

One row per plugin, must-use plugin and theme, plus WordPress itself (always ticked) and **Unidentified**. Unidentified covers notices that can't be traced to a specific plugin or theme, such as code in `wp-config.php` or a drop-in. It's ticked until you choose otherwise, because hiding things nobody can identify is risky.

The **Hidden notices** column shows how many different notices from each source are in the log. Click the number to jump to them.

### Options

- **New plugins**: hide or show notices from plugins and themes that don't have a saved choice yet.
- **Hide notices for**: everyone, or everyone except administrators. Administrators are users who can manage options.

### Hidden notices

The text of each hidden notice, newest first, with when it was last seen and on which screen. Image-only banners are listed as "No text: probably an image or banner." Entries older than 30 days drop off by themselves, and entries for a source disappear when you tick it, because its notices are showing again. **Clear log** empties the list.

The log stores text only, never the notice's HTML, so nothing in a notice can run on the settings page.

## Locking the list from wp-config.php

Add this to `wp-config.php` above the line that says "That's all, stop editing!":

```php
define( 'SJK_NOTICE_CONTROL_ALLOW', array( 'wordfence', 'updraftplus', 'theme:astra' ) );
```

When this is set:

- Only the sources in the list show notices. Everything else is hidden.
- The tickboxes on the settings page are greyed out.
- The **Hide notices for** option still works.
- A bare slug such as `wordfence` means the plugin in `wp-content/plugins/wordfence`.
- Unidentified notices are hidden unless you add `'other'` to the list.

## Source IDs

| ID | Meaning |
| --- | --- |
| `core` | WordPress itself. Always shown. |
| `plugin:wordfence` | A plugin, by its folder name. |
| `plugin:hello.php` | A single-file plugin, by its file name. |
| `mu:loader.php`, `mu:host` | A must-use plugin file or folder in `wp-content/mu-plugins`. |
| `theme:astra` | The active theme or its parent. |
| `other` | Anything that can't be traced, such as drop-ins or code in `wp-config.php`. |

Each ID is shown under its name on the settings page.

## For developers

Two filters:

```php
// Force a source's notices on or off.
add_filter( 'sjk_nc_show_notices', function ( $shown, $source_id ) {
	return 'plugin:woocommerce' === $source_id ? true : $shown;
}, 10, 2 );

// Turn hiding off for a particular user.
add_filter( 'sjk_nc_applies_to_user', function ( $applies ) {
	return 1 === get_current_user_id() ? false : $applies;
} );
```

## How it works

WordPress prints notices by running every function attached to four hooks: `admin_notices`, `network_admin_notices`, `user_admin_notices` and `all_admin_notices`. Just before that happens, Notice Control looks at each attached function and uses PHP's Reflection to find the file it was written in. The location of that file tells it which plugin, must-use plugin or theme the notice belongs to.

Functions from hidden sources still run, so anything else they do still happens. What they print is caught and logged instead of shown.

## What it won't catch

No script can catch every promotion in the dashboard. These get through:

- Banners a plugin prints on its own settings screens without using the notice hooks.
- Dashboard widgets, "Go Pro" menu items and upgrade links on the Plugins screen.
- Banners added by JavaScript after the page has loaded.

Also worth knowing:

- **It works per plugin.** Tick a backup plugin to see its failure warnings and you'll see its upsells too.
- **Shared libraries can confuse it.** Some libraries bundled in several plugins (Freemius is a common one) may only load from one of them, so their notices can be credited to the wrong plugin.
- **A few plugins use the notice hooks for other things.** If a plugin's own screen stops working properly while it's unticked, tick it.
- **Multisite:** settings are per site. It hasn't been tested on a network.
- **No automatic updates.** A plugin installed from GitHub won't update itself, so check here for new releases.

## Uninstalling

Deleting the plugin from the Plugins screen removes its two database entries, `sjk_nc_settings` and `sjk_nc_log`.

## Requirements

WordPress 6.0 or later and PHP 7.4 or later. Tested on WordPress 7.1.5 with PHP 8.3.

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).

Built by [Steve J King](https://stevejking.com).
