#!/usr/bin/env bash
# Puts the Kunena of this checkout into an unpacked Joomla, as links, so that the tests can use that Joomla
# (KUNENA_TEST_JOOMLA). Joomla does not have to be installed: the tests need its files, not its database.
# The CI runs this on a Joomla it has just unpacked (.github/workflows/main.yml).
#
#   bash tests/link-joomla.sh /path/to/joomla
#
# Not for a site in which Kunena is installed: a file or folder of Kunena which is there already stops it.
set -euo pipefail

src="$(cd "$(dirname "${BASH_SOURCE[0]}")/../src" && pwd)"
joomla="${1:?Usage: bash tests/link-joomla.sh /path/to/joomla}"

if [ ! -f "$joomla/libraries/loader.php" ]; then
  echo "link-joomla.sh: $joomla is not a Joomla." >&2
  exit 1
fi

link() {
  if [ -e "$joomla/$2" ] || [ -L "$joomla/$2" ]; then
    echo "link-joomla.sh: $joomla/$2 is there already." >&2
    exit 1
  fi

  mkdir -p "$(dirname "$joomla/$2")"
  ln -s "$src/$1" "$joomla/$2"
}

link site components/com_kunena
link admin administrator/components/com_kunena
link api api/components/com_kunena
link libraries/kunena libraries/kunena
link media/kunena media/kunena
link pkg_kunena.xml administrator/manifests/packages/pkg_kunena.xml
link libraries/kunena/kunena.xml administrator/manifests/libraries/kunena.xml
link media/kunena_media.xml administrator/manifests/files/kunena_media.xml

# plg_<group>_<name> is plugins/<group>/<name>.
for plugin in "$src"/plugins/plg_*_*/; do
  plugin="$(basename "$plugin")"
  name="${plugin#plg_}"
  link "plugins/$plugin" "plugins/${name%%_*}/${name#*_}"
done

# Joomla makes the list of the namespaces of the extensions again when it is not there.
rm -f "$joomla/administrator/cache/autoload_psr4.php"
