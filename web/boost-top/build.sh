#!/usr/bin/env bash
# boost-top: saytga qo'yiladigan fayllarni yig'ish (o'qib bo'lmaydigan JS + siqilgan CSS).
# O'qiladigan manba: bt-lower1.js / bt-lower1.css (shularni tahrirlang). Natija: dist/ (saytga shu qo'yiladi).
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p dist
npx -y javascript-obfuscator@4.1.1 bt-lower1.js --output dist/bt-lower1.js \
  --compact true --identifier-names-generator hexadecimal --rename-globals false \
  --string-array true --string-array-encoding base64 --string-array-threshold 0.8 --string-array-rotate true --string-array-shuffle true \
  --split-strings false --transform-object-keys false --unicode-escape-sequence false \
  --control-flow-flattening false --dead-code-injection false --self-defending false --debug-protection false --source-map false
npx -y csso-cli@4.0.2 bt-lower1.css -o dist/bt-lower1.css
sha1sum dist/bt-lower1.js dist/bt-lower1.css | cut -c1-12
