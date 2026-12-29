#!/usr/bin/env bash
# Tests the package as users get it: builds the Composer archive from a commit, installs it into an
# empty project and runs a small script against it. Run: scripts/package-check.sh [<commit>]
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
work=$(mktemp -d) # left in place, so a failure can be inspected
mkdir "$work/package" "$work/project"

# What GitHub serves to Packagist users: `git archive` applies the export-ignore rules.
git archive "${1:-HEAD}" | tar -x -C "$work/package"

expected=$'LICENSE\nREADME.md\nSECURITY.md\ncomposer.json\nskills\nsrc'
actual=$(cd "$work/package" && find . -mindepth 1 -maxdepth 1 | sed 's|^\./||' | LC_ALL=C sort)
if [ "$actual" != "$expected" ]; then
    echo 'The archive has other top-level files than expected (fix .gitattributes, or this list):' >&2
    diff <(echo "$expected") <(echo "$actual") >&2 || true
    exit 1
fi

cd "$work/project"
# Packagist is off, so a runtime dependency that slipped into composer.json fails the install.
cat > composer.json <<'JSON'
{
    "repositories": [
        {
            "type": "path",
            "url": "../package",
            "options": { "symlink": false, "versions": { "plumberphp/result-php": "1.0.0" } }
        },
        { "packagist.org": false }
    ],
    "require": { "plumberphp/result-php": "1.0.0" }
}
JSON
composer install --no-dev --no-interaction --no-progress

cat > smoke.php <<'PHP'
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use function Plumber\Result\{err, from_array, gen, ok};

$sum = gen(function () {
    $a = yield from ok(1)->bind();
    $b = yield from ok(2)->bind();

    return ok($a + $b);
});

echo json_encode([$sum, err('e'), from_array(['ok' => true])], JSON_THROW_ON_ERROR);
PHP
expected='[{"ok":true,"value":3},{"ok":false,"error":"e"},{"ok":true,"value":null}]'
actual=$(php -d error_reporting=-1 -d display_errors=1 smoke.php)
if [ "$actual" != "$expected" ]; then
    printf 'The smoke script printed\n  %s\ninstead of\n  %s\n' "$actual" "$expected" >&2
    exit 1
fi

echo 'package: OK'
