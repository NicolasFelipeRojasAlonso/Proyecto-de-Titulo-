#!/usr/bin/env bash
# Publica el prototipo en Apache (puerto 80). Requiere contraseña de sudo una vez.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"

echo "→ Compilando frontend..."
npm run build:apache

echo "→ Copiando archivos a /var/www/html/bienestar ..."
sudo mkdir -p /var/www/html/bienestar
sudo rsync -a --delete dist/ /var/www/html/bienestar/

echo "→ Activando configuración Apache..."
sudo cp "$ROOT/apache/bienestar.conf" /etc/apache2/conf-available/bienestar.conf
sudo a2enmod rewrite 2>/dev/null || true
sudo a2enconf bienestar 2>/dev/null || sudo ln -sf ../conf-available/bienestar.conf /etc/apache2/conf-enabled/bienestar.conf
sudo systemctl reload apache2

echo ""
echo "Listo en esta PC: http://127.0.0.1/bienestar/"
echo "Desde Internet (si el router reenvía el puerto 80): http://186.106.40.120/bienestar/"
