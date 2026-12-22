# Detecting the version of Kunena

For developers of an extension (component, module, plugin) which uses the API of Kunena: how to check that Kunena is there, that it
is recent enough, and that the forum is online.

Use the methods below. Do not read the version from the manifest file or from the database: Kunena can be half installed or offline
at that moment, and using its API then ends in an error page or damages data.

## The check

The plugin *System - Kunena Forum* loads the library of Kunena on every request. A site without Kunena, or with this plugin disabled,
does not have the class `KunenaForum`.

```php
use Kunena\Forum\Libraries\Forum\KunenaForum;

if (
    !class_exists(KunenaForum::class)
    || !KunenaForum::isCompatible('7.1')
    || !KunenaForum::installed()
    || !KunenaForum::enabled()
) {
    return;
}

// The API of Kunena can be used here.
```

Do the check at the moment you need Kunena (in the event of your plugin, in the dispatcher of your module), not in the constructor of a
system plugin: the library may not be loaded yet.

## The methods

| Method | Returns |
| --- | --- |
| `KunenaForum::isCompatible('7.1')` | `true` when the installed version is this version or a later one. Ask for the oldest version your extension works with, with two numbers: `'8.0'` also accepts the release candidates of 8.0.0, `'8.0.0'` does not. A version below 6.0 always gives `false`. |
| `KunenaForum::installed()` | `true` when Kunena is completely installed. It is `false` while an installation or an update runs. |
| `KunenaForum::enabled()` | `true` when the component is enabled and the forum is online. In an offline forum, the administrators still get `true`; use `enabled(false)` to leave them out. |
| `KunenaForum::version()` | The full version, for example `8.0.0`. |
| `KunenaForum::versionMajor()` | The version without its last number, for example `8.0`. |

Check both `installed()` and `enabled()`: an online forum can be in the middle of an update. Leave out `enabled()` only when your extension
must go on working while the forum is offline.

To compare two versions yourself, use `version_compare()` of PHP. A later release of the same series (8.0.1, 8.0.2...) does not break an
extension which works with the first one. What changed between 7.1 and 8.0 is in
[Upgrading code to Kunena 8.0](../upgrading-to-8.0.md).
