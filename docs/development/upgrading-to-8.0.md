# Upgrading code to Kunena 8.0

This page is for the developers of extensions, plugins and integrations which use the code of Kunena, and for sites with their own
code on top of it. It lists the PHP classes, methods, tasks, events and bundled libraries which Kunena 8.0 removed or changed since
Kunena 7.1, and what replaces them.

The scripts, layouts, HTML helpers, template settings and language strings are in
[Upgrading a template to Kunena 8.0](../templates/upgrading-to-8.0.md).

The lists below come from a comparison of the public and protected API of the two versions (every class, method signature,
constant and property under `src`, without the third-party libraries), and of the events, the configuration and the database
schema.

## Requirements

| | Kunena 7.1 | Kunena 8.0 |
| --- | --- | --- |
| Joomla | 5.4.10 | 6.2.2 |
| PHP | 8.3 | 8.4.1 |

Code that still calls an API which Joomla 6 removed (the deprecated parts of Joomla 4 and 5) stops on Kunena 8.0 too, because Kunena
8.0 runs on Joomla 6 only.

## Find what your code still uses

Run these searches in the folder of your extension. Each hit points to a section of this page.

```bash
grep -rnE "KunenaBBCodeEditor|onKunenaBBCodeEditorInit|KunenaApplication|KunenaViewTopics?\b|ApplicationTopic(Flat|Indented|Threaded)Display" .
grep -rnE "sendNotification\(|KunenaCategoryHelper::recount\(|filterByUserUnread\(|removeOrphanedAttachments|checkpermissions\(" .
grep -rnE "kunenagrid\.(boolean|behavior|order|orderUp|orderDown|checkedOut)|kunenaforum\.sortablelist|Kunenaforum::sortablelist" .
grep -rnE "plugins\.resync|layout=galleryimages|Application/attachment\.php|Pedrollo\\\\GravatarLib" .
grep -rnE "socials->(google|skype|yim)\b" .
grep -rnE "Site.+View.+(Category|Credits|Default|Home|Inbox|Misc|Search|Statistics|Topic|User).+HtmlView|KunenaModelSchema|KunenaTableObject" .
grep -rnE "extends +[A-Za-z\\]*(Kunena(Attachment|Announcement|Category|Message|Topic|Upload|BBCodeLibrary)|Display|TopicController|UserController|Model)\b" .
```

## Removed classes

| Removed | Why | Use instead |
| --- | --- | --- |
| `Kunena\Forum\Libraries\BBCode\KunenaBBCodeEditor`, with `KunenaBBCodeEditorElement`, `KunenaBBCodeEditorButton` and `KunenaBBCodeEditorSeparator` | They built the buttons of the markItUp editor into a `markitup.editor.js` which nothing loaded. | Nothing. The editors are CKEditor 5 and SCEditor. |
| `Kunena\Forum\Site\KunenaApplication` (`site/src/Application/attachment.php`) | The light application of Kunena 2 for the attachments. It could be opened without the router of Joomla, and it showed the paths of the server in an error. | The attachments are served by the component: `KunenaAttachment::getUrl()`, which routes `index.php?option=com_kunena&view=attachment&id=<id>&format=raw`. |
| `KunenaViewTopic` and `KunenaViewTopics` (`site/src/View/Topic/HtmlViewJson.php`, `HtmlViewRaw.php`, `site/src/View/Topics/HtmlViewJson.php`) | Views of Kunena 2 without a namespace, extending a class which no longer exists. They could not be loaded. | Nothing. |
| `Kunena\Forum\Site\Controller\Application\Topic\Flat\ApplicationTopicFlatDisplay`, and the `Indented` and `Threaded` ones | The topic layouts are chosen by `getTopicLayout()` and shown by the display controller of the topic. | Addresses with `layout=flat`, `threaded` or `indented` open the topic page in that layout. |
| `Kunena\Forum\Site\View\<name>\HtmlView` of `Category`, `Credits`, `Default`, `Home`, `Inbox`, `Misc`, `Search`, `Statistics`, `Topic` and `User` (`site/src/View`) | The views of the templates without pages. Every page of the site is shown by a display controller, and an address which came to one of these views was a 404. | The display controllers (`site/src/Controller`) and the layouts. `KunenaForum::display()` still shows the lists of `Topics`. |
| `Kunena\Forum\Libraries\Install\KunenaModelSchema` and `Kunena\Forum\Libraries\Table\KunenaTableObject` | Nothing used them. | The SQL files of `admin/sql`, and the tables of Joomla (`Joomla\CMS\Table\Table`). |

## Removed methods

| Removed | Use instead |
| --- | --- |
| `KunenaMessage::sendNotification($url, $approved)` (deprecated in 7.1) | `KunenaMessage::processNotification($url, $approved, $type)`. |
| `KunenaCategoryHelper::recount($categories)` (deprecated in 7.0) | `KunenaCategoryHelper::recountBatch($categories, $batchSize = 50)`. |
| `Kunenaforum::sortablelist()` (`HTMLHelper::_('kunenaforum.sortablelist', ...)`) | Nothing: the jQuery UI sortable it used is removed. |
| `Kunenagrid::boolean()`, `behavior()`, `order()`, `orderUp()`, `orderDown()`, `checkedOut()` | Nothing called them. See [the template guide](../templates/upgrading-to-8.0.md#removed-layouts-html-helpers-and-events). |
| `PluginsController::resync()` (the task `plugins.resync` of the backend) | Nothing: it rebuilt the file of the markItUp editor. |
| `KunenaViewUser::displayGalleryimages()` (`view=user&layout=galleryimages&format=raw`) | The JSON task `index.php?option=com_kunena&view=user&task=galleryimages&format=json&<token>=1&gallery_name=<name>`. |
| `UserItem::displayCategoriesSubscriptions()` | Nothing called it: the tab of the profile shows the list of the categories. |
| `UserEditAvatarDisplay::getGallery()` and its property `$imageFilter` | The avatar gallery is read by the task `galleryimages` above. |

## Changed signatures

These changes can break a call written for 7.1, or a class which extends the class of Kunena and overrides the method.

| Method | 7.1 | 8.0 |
| --- | --- | --- |
| `KunenaTopicFinder::filterByUserUnread()` | `(KunenaUser $user)` | `(KunenaUser $user, int $allReadTime)`. Pass `(int) KunenaFactory::getSession()->getAllReadTime()`, the "mark all read" time of the user. |
| `TopicController::checkpermissions()` (protected) | `($attachment_userid)` | `(KunenaAttachment $attachment)`: the rule of the attachment itself, its uploader or a moderator of its category. |
| `TopicController::removeOrphanedAttachments()` | public, so a task `topic.removeOrphanedAttachments` | protected: no longer a task which a URL can call. |
| `KunenaControllerBase::__serialize()` / `__unserialize()` | `__serialize()` returned a string, `__unserialize($input)` | `__serialize(): array`, `__unserialize(array $data): void`, as PHP requires. |

New optional parameters, which a call of 7.1 does not need but an override must accept:

- `KunenaTopic::lock($value = 1, string $reason = '')`: the reason of the lock.
- `KunenaAvatar::getLink(KunenaUser $user, $class, $sizex, $sizey, string $online = '')`.
- `KunenaUserSocials::getInstance($userid = 0, $useCache = true, ?string $json = null)` and `KunenaUserSocials::load(?string $json = null)`.
- `KunenaDiagnostics::getItems(string $function, int $limit = 0)`.
- `KunenaMessage::attachEmailBody(..., int $recipientId = 0, bool $follower = false, bool $approvedAuthor = false)` (protected).
- `MessageList::displayTimeFilter($id, $attrib = null)` and `TopicList::displayTimeFilter($id, $attrib = null)`: the default
  attributes are set inside the method.

Return types that are more exact now, which matters for a strict comparison such as `=== true`:

- `KunenaCategory::getPosts()`: `int`, the number of posts (it was declared `bool`).
- `KunenaAnnouncement::getTaskUrl()`: `bool|string`.
- `KunenaMessageHelper::getLastUserIP()`: `string|false`.
- `KunenaTree::getLevel()`: `int|false`, the level (it returned a boolean).
- `KunenaMessageFinder::filterByCategories()`: `KunenaMessageFinder`, for chaining.
- `KunenaFactory::getApplication()`: can also be the `ApiApplication` of Joomla, for the REST API.

### Protected methods with a return type

About 170 protected methods which had no return type in 7.1 have one now. A class which extends a class of Kunena and overrides
such a method without the type stops with the fatal error "Declaration of ... must be compatible with ...". The methods which an
extension is most likely to override:

| Methods | Return type |
| --- | --- |
| `before()` of the display controllers of the pages and their parts (`site/src/Controller`) | `void`; `bool` in `AnnouncementEditDisplay`, `TopicFormCreateDisplay`, `WidgetAnnouncementDisplay`, `WidgetLoginDisplay`, `WidgetMenuDisplay` and `WidgetStatisticsDisplay` |
| `prepareDocument()` of the same controllers | `void` |
| `authorise...()` of `KunenaAttachment`, `KunenaAnnouncement`, `KunenaCategory`, `KunenaMessage` and `KunenaTopic` | `?KunenaExceptionAuthorise`; `false\|KunenaExceptionAuthorise\|null` for `authorisePermdelete()` and `KunenaMessage::authoriseEditTime()` |
| `saveInternal()` of `KunenaAnnouncement` and `KunenaCategory` | `bool` |
| `checkFileSize...()` of `KunenaUpload` | `false\|int` |
| `KunenaBBCodeLibrary::renderAttachment()`, `TopicController::removeLinksInMessage()` | `string` |
| `canSubscribe()` of the forms of a topic, `TopicController::checkMaxLinks()` | `bool` |
| `populateState()` of the models | `void` |

Add the same type to your method. That works on 7.1 too: a method may have a return type which the method of its parent class does
not have. The base class `KunenaControllerDisplay` has no return types on `before()`, `after()` and `prepareDocument()`, so a
controller which extends it directly needs no change.

## Removed properties

`KunenaUserSocials` no longer has `$google`, `$skype` and `$yim`: Google+, Skype and Yahoo Messenger are shut down. The social
websites of a profile are managed in the backend (*Components, Kunena Forum, Social websites*).

## Events

- The event `onKunenaBBCodeEditorInit` is removed, together with `KunenaBBCodeEditor`. A plugin which listened to it is no longer
  called.
- New events: `onKunenaAfterAttachmentUpload`, `onKunenaCheckSpam`, `onKunenaGetIpLocation`, `onKunenaInboxView` and
  `onKunenaReportMessage`.
- `onContentPrepare` of the content plugins of Joomla still runs on the messages. An administrator can now limit it to chosen
  content plugins (see [content plugins](../8.0/features/content-plugins.md)).
- The option **Robots** of a menu item of the forum counts for the topics too: they were always "index, follow". Check it before the
  update: with *noindex* the search engines drop the topics.
- **Run plugins on** *Bodies* and *Section headers* (plugin *System - Kunena Forum*) works now: the choice did nothing before. Check it
  before the update: with *Bodies*, the content plugins run on every post of the members, who can then use their tags, such as
  `{loadmoduleid 12}`. Choose the content plugins which you want there.
- [plugin-events.md](plugin-events.md) describes every event, with its arguments.

## Plugins which are add-ons now

These plugins came with Kunena 7.1 and are no longer in the package of Kunena 8.0. Their code is in the repository
[Kunena-Addons](https://github.com/Kunena/Kunena-Addons) (`plugins/kunena`), and each is installed on its own:

| Plugin | Connects the forum to |
| --- | --- |
| `plg_kunena_comprofiler` | Community Builder |
| `plg_kunena_community` | JomSocial |
| `plg_kunena_easyblog` | EasyBlog |
| `plg_kunena_easysocial` | EasySocial |

The names, the namespaces (`Kunena\Forum\Plugin\Kunena\...`) and the options are the same, so an add-on is installed over the
plugin of Kunena 7.1 and keeps its settings. An update to Kunena 8.0 leaves the plugin of 7.1 on a site which has the other
extension, with a notice to install the add-on, and removes it from a site which does not. What is left of such a plugin is found
by the tool "Prune old files" (Kunena > Tools), by the same rule. The rules of the points of JomSocial
(`components/com_kunena/jomsocial_rule.xml`) come with its plugin too, which puts them there.

The plugin for UddeIM (`plg_kunena_uddeim`) is no longer developed, and there is no add-on for it. An update to Kunena 8.0 leaves
the plugin of 7.1 on a site which has UddeIM, and removes it from a site which does not.

## Bundled libraries

The libraries in `libraries/kunena/External` are for Kunena itself. Do not use them from an extension: they can change or go
away in any version.

- The Gravatar library of 2011 (`Pedrollo\GravatarLib\Gravatar`, `External/Emberlabs`) is removed. The Gravatar plugin builds its
  addresses with its own `Kunena\Forum\Plugin\Kunena\Gravatar\Helper\GravatarUrl` (SHA-256, https, sizes up to 2048).
- scssphp, which compiles the style sheets of the templates, goes from 1.10 to 2.1 (namespace `KunenaScssPhp\ScssPhp`, as before).
  Its new dependencies `league/uri` and `symfony/filesystem` are bundled with it.
- The SVG avatars are cleaned with `enshrined/svg-sanitize` 1.1.1 of Joomla (`libraries/vendor`). Kunena does not bundle it: that
  version comes with Joomla 6.2.1 and later (the minimum of Kunena 8.0 is 6.2.2).

## The scripts

Kunena 8.0 no longer loads jQuery, and its scripts are plain JavaScript. An extension which adds a script to the pages of the forum
and uses jQuery must load it itself (`$wa->useScript('jquery')`) or be rewritten. The removed libraries (CKEditor 4, Fancybox,
bootstrap-datepicker, jQuery File Upload, Tribute, Sisyphus, rating.js) and the JavaScript API which replaces them are in
[the template guide](../templates/upgrading-to-8.0.md#removed-libraries-and-what-replaces-them).

## Unchanged

- **Configuration**: one option of 7.1 is removed, `rssOldTitles`, which did nothing (8.0 adds 44).
- **Database**: no table and no column is removed. Five tables get a primary key in place of a unique index, on the same columns:
  `#__kunena_aliases` (`alias`), `#__kunena_polls_users` (`pollid`, `userid`), `#__kunena_thankyou` (`postid`, `userid`),
  `#__kunena_user_read` and `#__kunena_user_topics` (`user_id`, `topic_id`). A query which inserts a row twice now fails on the
  key, as it already did on the unique index.
- **Plugins**: none removed. New: `plg_kunena_acl`, `plg_kunena_geoip`, `plg_kunena_inbox`, `plg_kunena_reports` and
  `plg_webservices_kunena`.

## Still deprecated

`KunenaUser::__get()` (deprecated since 6.4.2): read the properties of the user directly, `$user->name` instead of a magic
property which the method maps. It will be removed in a later version.

---

[← Plugin events](plugin-events.md) · [Upgrading a template to Kunena 8.0](../templates/upgrading-to-8.0.md)
