#!/usr/bin/env bash
# Publicar en Apache (puerto 80) para acceso vía IP pública sin abrir 5173.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"
npm run build:apache
sudo mkdir -p /var/www/html/bienestar
sudo rsync -a --delete dist/ /var/www/html/bienestar/
sudo tee /var/www/html/bienestar/.htaccess >/dev/null <<'EOF'
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteBase /bienestar/
  RewriteRule ^index\.html$ - [L]
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteCond %{REQUEST_FILENAME} !-d
  RewriteRule . /bienestar/index.html [L]
</IfModule>
EOF
echo "Listo. Prueba: http://186.106.40.120/bienestar/ (si el router reenvía el puerto 80 a esta PC)."
