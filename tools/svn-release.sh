#!/usr/bin/env bash
# Publishes the plugin to the WordPress.org SVN repository:
#   statwrite/       -> trunk/ and tags/<Stable tag>/
#   wp-org-assets/   -> assets/ (banners, icons, screenshots)
# Usage: tools/svn-release.sh            (svn asks for the SVN password at commit)
#        WC=/path/to/checkout tools/svn-release.sh
set -euo pipefail

REPO="https://plugins.svn.wordpress.org/statwrite"
USER_NAME="mrnoctis"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WC="${WC:-$HOME/statwrite-svn}"
VER="$(grep -m1 '^Stable tag:' "$ROOT/statwrite/readme.txt" | awk '{print $3}')"
HEADER_VER="$(grep -m1 'Version:' "$ROOT/statwrite/statwrite.php" | awk '{print $NF}')"

if ! command -v svn >/dev/null && [ -x "$HOME/.local/opt/svn/usr/bin/svn" ]; then
	export PATH="$HOME/.local/opt/svn/usr/bin:$PATH"
fi
command -v svn >/dev/null || { echo "Subversion is not installed. Run: sudo apt install subversion"; exit 1; }
command -v rsync >/dev/null || { echo "rsync is not installed. Run: sudo apt install rsync"; exit 1; }
[ -n "$VER" ] || { echo "No Stable tag in readme.txt"; exit 1; }
[ "$VER" = "$HEADER_VER" ] || { echo "readme Stable tag ($VER) and plugin Version ($HEADER_VER) differ"; exit 1; }

retry() { local n=0; until "$@"; do n=$((n + 1)); [ $n -ge 5 ] && return 1; echo "Retrying ($n)..."; sleep 4; done; }

if [ ! -d "$WC/.svn" ]; then
	retry svn checkout "$REPO" "$WC"
else
	retry svn update "$WC"
fi

cd "$WC"
mkdir -p trunk tags assets

if svn info --non-interactive "$REPO/tags/$VER" >/dev/null 2>&1; then
	echo "tags/$VER already exists in SVN. Raise the version (plugin header + Stable tag) before releasing again."
	exit 1
fi

rsync -a --delete --exclude .svn "$ROOT/statwrite/" trunk/
rsync -a --delete --exclude .svn "$ROOT/wp-org-assets/" assets/
mkdir -p "tags/$VER"
rsync -a --delete --exclude .svn "$ROOT/statwrite/" "tags/$VER/"

svn add --force --quiet trunk assets tags
svn status | awk '/^!/ {print $2}' | xargs -r svn rm --quiet

for f in assets/*.png; do svn propset --quiet svn:mime-type image/png "$f"; done

echo
echo "Changes to commit (version $VER):"
svn status
echo
read -r -p "Commit these changes to WordPress.org as $USER_NAME? [y/N] " ok
[ "$ok" = "y" ] || [ "$ok" = "Y" ] || { echo "Nothing committed."; exit 0; }

retry svn commit --username "$USER_NAME" -m "Release $VER"
echo "Done. The plugin page updates at https://wordpress.org/plugins/statwrite/ within a few minutes."
