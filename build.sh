#!/usr/bin/env bash
# Gera o zip de instalação, com a pasta savitri-access/ na raiz.
set -euo pipefail

cd "$(dirname "$0")"
root="$PWD"
out="$(cd ../.. && pwd)/artifacts/savitri-access.zip"
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT

mkdir -p "$stage/savitri-access"
cp -r "$root"/savitri-access.php "$root"/readme.txt "$root"/README.md \
      "$root"/includes "$root"/assets "$stage/savitri-access/" 2>/dev/null || \
cp -r "$root"/savitri-access.php "$root"/includes "$root"/assets "$stage/savitri-access/"

rm -f "$out"
( cd "$stage" && zip -qr "$out" savitri-access -x "*.DS_Store" )

echo "gerado: $out"
unzip -l "$out" | tail -2
