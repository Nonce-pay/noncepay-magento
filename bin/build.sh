#!/bin/bash
# Builds dist/noncepay-magento.zip: app/code/NoncePay/Payment/ to unzip into the Magento root.
set -euo pipefail
cd "$(dirname "$0")/.."
target=dist/noncepay-magento/app/code/NoncePay/Payment
rm -rf dist && mkdir -p "$target"
rsync -a \
  --exclude='.DS_Store' --exclude='/.git' --exclude='/.gitignore' --exclude='/.gitattributes' \
  --exclude='/bin' --exclude='/dev' --exclude='/dist' --exclude='/Test' --exclude='/phpunit.xml.dist' \
  ./ "$target/"
(cd dist/noncepay-magento && zip -qr ../noncepay-magento.zip app)
rm -rf dist/noncepay-magento
echo "dist/noncepay-magento.zip"
