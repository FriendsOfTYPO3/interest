#!/usr/bin/env bash
#
# Updates the version number, commits it to a new release branch, and pushes the branch.
#
# Usage: composer release:branch x.y.z

set -euo pipefail

version="${1:-}"
branch="prepare-release-${version//./}"

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Usage: composer release:branch x.y.z" >&2
    exit 1
fi

if ! git diff --quiet HEAD; then
    echo "You have uncommitted changes. Commit or stash them first." >&2
    exit 1
fi

git switch --create "$branch"

perl -pi -e "s/^(\t\"version\": \")[^\"]+/\${1}$version/" composer.json
perl -pi -e "s/^(    'version' => ')[^']+/\${1}$version/" ext_emconf.php

git commit --message "[RELEASE] Version $version" composer.json ext_emconf.php
git push --set-upstream origin "$branch"
