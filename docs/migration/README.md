# Migration

Use the **Kunena Importer** to move another forum, or a very old Kunena, into Kunena 8.0. It copies the forum, its users and its
files. The links of most forums go to the same page in Kunena afterwards.

> [!NOTE]
> You do not need the importer for Kunena 6 or 7: these are upgraded in place, see
> [Upgrade](https://github.com/Kunena/Documentations/blob/master/basics/upgrade/README.md).

## What can be imported

| Where the forum is | Forums |
| --- | --- |
| Next to Joomla, on the same server | phpBB 2 (2.0.19 or later), phpBB 3.0 to 4.0, SMF 2.0 and 2.1, MyBB 1.8, vBulletin 3.8 and 4, FluxBB 1.4 and 1.5, PunBB 1.4, Flarum 1 and 2, PNphpBB2 |
| In a WordPress site on the same server | bbPress 2, wpForo 2 and 3, Simple:Press 6 |
| In a Joomla 3 site on the same server | Kunena 4 and 5, Meela |
| In the database of this Joomla site | FireBoard, Kunena 1.0 to 1.5, JoomlaBoard, SimpleBoard, Agora, ccBoard, ChronoForums 2, Discussions, Joo!BB, Modern Forum, Ninjaboard, TF Forum |

It also copies the profiles of Community Builder and JomSocial into Kunena.

The importer copies the categories, topics, messages, polls, attachments, users with their profiles and avatars, ranks,
subscriptions, moderators, emoticons, announcements, thank-yous and bans, as far as the old forum has them. HTML in the messages
becomes BBCode.

### From an old Kunena

| You have | What to do |
| --- | --- |
| FireBoard, Kunena 1.0 to 1.5 | Import it. The tables `#__fb_...` must be in the database of the new site, with its table prefix, and the users must have kept their ids when Joomla was migrated. |
| Kunena 1.6 to 3.0 | The importer does not read these versions. Upgrade the old site to [Kunena 4.0.12](https://github.com/Kunena/Kunena-Forum/releases/tag/4.0.12) first, then import that. |
| Kunena 4 or 5 on Joomla 3 | Import it from the folder of the Joomla 3 site. |
| Kunena 6 or 7 | Do not import it: upgrade it. |

## Before you start

- The new site needs **Joomla 6, PHP 8.4 and Kunena 8.0**, installed and working (Kunena 8.0 itself needs Joomla 6.2.2 or later).
- The files of the old forum must be on the same server, in a folder which Joomla can read, and its database must still work:
  the importer reads the database settings from the configuration of the old forum. It must be MySQL or MariaDB.
- Try the import on a copy of your site first. For the real import, turn both sites offline, so that no new posts are missed.

> [!WARNING]
> Make a backup of the files and the database of the new site. An import **replaces** the forum which is in Kunena now: its
> categories, topics and messages are deleted first.

## Step 1: Install the importer

Download the package `pkg_kunenaimporter` from the [download page](https://www.kunena.org/download) of kunena.org and install it with
**System > Install > Extensions**.

If it is not there yet, build it from the branch `v8` of
[Kunena/com_kunenaimporter](https://github.com/Kunena/com_kunenaimporter/tree/v8). The package is written to the folder `dist`:

```bash
git clone --branch v8 https://github.com/Kunena/com_kunenaimporter.git
cd com_kunenaimporter
php build/build.php
```

The package has the component and two plugins, which are enabled for you: one lets the users sign in with their old password, the
other redirects the old links.

## Step 2: Choose the forum

Go to **Components > Kunena Importer** and click the forum you import from. Only a Super User can do this.

![The forums which can be imported](images/choose-forum.webp)

The box **Detection** shows whether the forum, its database and its version were found.

## Step 3: Settings

These settings are there for every forum with users of its own, so not for a forum in the database of this Joomla site.

![The settings of an import](images/import-settings.webp)

- **Path to the forum**: the folder of the old forum, relative to the folder of Joomla, for example `forum` or `../phpbb`. For
  Kunena 4 or 5 it is the folder of the Joomla 3 site, for a WordPress forum the folder of WordPress. Leave it empty to let the
  importer look for it.
- **Users**: keep *The users are already in Joomla (a bridge)*.
- **Create missing users**: choose *Yes*, unless every user of the old forum already has an account in Joomla. With *No*, the
  messages of the others are shown as written by a guest.

Click **Save Settings**.

> [!CAUTION]
> The other choice of **Users**, *Import the users of the forum*, **deletes all users of Joomla except the Super Users** when the
> users are imported. The importer asks before it does so. Use it only on a new site without users of its own, together with **Create missing users** = *Yes*.

## Step 4: Check

Click **Check**. It imports nothing, and tells you:

- what is in Kunena now and will be replaced;
- how many users of Joomla the import deletes, if you chose that in the settings;
- which users of the old forum are also users of Joomla, and which ones need your choice;
- which categories have an access level or user group which this site does not have: nobody sees them until you change it;
- which attachments have no file;
- which HTML and BBCode in the messages Kunena does not know.

Of a large forum, only the first 5,000 users, attachments and messages are checked.

## Step 5: Import

1. Leave everything selected, and click **Import**.
2. Keep the page open until it is done: a large forum is imported in batches.
3. Read the **Report of the import** under the list. It compares the old forum with Kunena and shows the first errors. All errors
   are in the file `kunenaimport-YYYYMMDD.php` in the log folder of Joomla.

You can import a part again: select it and click **Import**. What was imported for that part is deleted first.

### A large forum: use the console

The console has no time limit, needs no open page, and continues where it stopped. Run it in the folder of Joomla. It uses the
forum and the settings which you chose above.

```bash
php cli/joomla.php kunenaimporter:import --check
php cli/joomla.php kunenaimporter:import
php cli/joomla.php kunenaimporter:import --report
```

An import which deletes the users of Joomla (see Step 3) asks first. In a script it stops, unless you add `--delete-users`.

`php cli/joomla.php help kunenaimporter:import` shows all options.

## Step 6: Users who need your choice

A user of the old forum goes to the Joomla user with the same email address. When only the username is the same, it may be another
person: the importer creates no account and leaves the choice to you.

Click **Users** in the toolbar, show the **Conflicts**, and open each user. Choose the Joomla user, or create a new one. The messages
move to that user at once.

Users whose account was made by the importer sign in with the password of the old forum. Two groups cannot:

- a user who already had an account in Joomla keeps the password of Joomla;
- a user who can sign in to the administrator needs a new password.

## Step 7: Finish

1. Click **Recount Statistics** in the importer.
2. Go to **Components > Kunena Forum > Categories** and check the permissions of every category.
3. Open the forum as a guest and as a normal user. Look at some old topics with quotes, images and attachments.
4. Turn the site online again.

### The old links

For a standalone forum and a WordPress forum, the importer sends the links of the old topics, posts, forums and profiles to the same
page in Kunena (301), so search engines and other websites keep finding them. This works when:

- the old forum is no longer at its old address: its folder is renamed or removed, or its domain points to the new site;
- unknown addresses go to Joomla: **Use URL Rewriting** is on, with the `.htaccess` of Joomla;
- the plugin *System - Kunena Importer: old forum links* stays enabled.

The links of a forum which ran in Joomla (such as FireBoard or Kunena 4 and 5) are not redirected.

> [!IMPORTANT]
> Do not uninstall the importer after the import. The old links, and the old passwords of the users who did not sign in yet, need
> its plugins and its table.

Keep a backup of the old forum until you are sure that everything is in Kunena.

## Help

Report a problem with the importer in its [issues on GitHub](https://github.com/Kunena/com_kunenaimporter/issues), with the name and the
version of the old forum and the errors of the report.
