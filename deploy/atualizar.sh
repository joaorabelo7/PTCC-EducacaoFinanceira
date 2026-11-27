#!/usr/bin/env bash
# =====================================================================
# AFDE — instala/atualiza dependências e serviços no EC2.
# Rode DENTRO da pasta do projeto no servidor, depois de copiar o código novo:
#
#     cd /var/www/html          # (ou onde o projeto estiver)
#     sudo bash deploy/atualizar.sh
#
# Pode ser executado quantas vezes quiser (é idempotente).
# =====================================================================
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VENV="/opt/afde-venv"

if [[ $EUID -ne 0 ]]; then
    echo "Rode com sudo: sudo bash deploy/atualizar.sh"; exit 1
fi

# --- Ubuntu/Debian ou Amazon Linux? ---------------------------------
if command -v apt-get >/dev/null 2>&1; then
    WEB_USER="www-data"; APACHE_SVC="apache2"
else
    WEB_USER="apache";   APACHE_SVC="httpd"
fi
echo "==> Projeto: $APP_DIR | usuário web: $WEB_USER | Apache: $APACHE_SVC"

if [[ ! -f "$APP_DIR/.env" ]]; then
    echo "!! Arquivo $APP_DIR/.env não encontrado."
    echo "   Copie o .env da versão antiga (ou .env.example) e preencha antes de continuar."
    exit 1
fi

# --- PHP: Composer (login com Google) -------------------------------
if command -v composer >/dev/null 2>&1; then
    echo "==> composer install"
    (cd "$APP_DIR" && sudo -u "$(stat -c %U "$APP_DIR")" COMPOSER_HOME=/tmp/composer composer install --no-dev --no-interaction --optimize-autoloader) \
        || (cd "$APP_DIR" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --optimize-autoloader)
else
    echo "!! composer não instalado — o login com Google não vai funcionar até instalar (veja o guia)."
fi

# --- Node: brapi ------------------------------------------------------
if command -v npm >/dev/null 2>&1; then
    echo "==> npm ci"
    (cd "$APP_DIR" && npm ci --omit=dev --no-audit --no-fund)
else
    echo "!! Node.js/npm não instalado — a calculadora (brapi) não vai funcionar."
fi

# --- Python: venv único para as 3 APIs Flask --------------------------
echo "==> Python venv em $VENV"
[[ -x "$VENV/bin/python" ]] || python3 -m venv "$VENV"
"$VENV/bin/pip" install --upgrade pip -q
"$VENV/bin/pip" install -q -r "$APP_DIR/deploy/requirements-servidor.txt"

# --- Permissões -------------------------------------------------------
echo "==> Permissões de upload e .env"
mkdir -p "$APP_DIR/uploads/perfis" "$APP_DIR/uploads/banners" "$APP_DIR/analise-de-extrato/temp" \
         "$APP_DIR"/community/uploads/{chat,groups,social,thumbs,videos}
chown -R "$WEB_USER":"$WEB_USER" "$APP_DIR/uploads" "$APP_DIR/community/uploads" "$APP_DIR/analise-de-extrato/temp"
chmod -R u+rwX,g+rwX "$APP_DIR/uploads" "$APP_DIR/community/uploads" "$APP_DIR/analise-de-extrato/temp"
chown root:"$WEB_USER" "$APP_DIR/.env"
chmod 640 "$APP_DIR/.env"

# --- Serviços systemd -------------------------------------------------
echo "==> Instalando serviços systemd"
for unit in afde-brapi afde-extrato afde-admin-api afde-ia; do
    sed -e "s#__APP_DIR__#$APP_DIR#g" -e "s#__USER__#$WEB_USER#g" -e "s#__VENV__#$VENV#g" \
        "$APP_DIR/deploy/systemd/$unit.service" > "/etc/systemd/system/$unit.service"
done
systemctl daemon-reload
for unit in afde-brapi afde-extrato afde-admin-api afde-ia; do
    systemctl enable "$unit" >/dev/null 2>&1 || true
    systemctl restart "$unit"
done

# --- Apache -------------------------------------------------------------
echo "==> Apache"
if [[ "$APACHE_SVC" == "apache2" ]]; then
    a2enmod proxy proxy_http headers rewrite >/dev/null
    sed "s#^Define APP_DIR .*#Define APP_DIR $APP_DIR#" "$APP_DIR/deploy/apache-afde.conf" > /etc/apache2/conf-available/afde.conf
    a2enconf afde >/dev/null
    apache2ctl configtest
else
    sed "s#^Define APP_DIR .*#Define APP_DIR $APP_DIR#" "$APP_DIR/deploy/apache-afde.conf" > /etc/httpd/conf.d/afde.conf
    httpd -t
fi
systemctl reload "$APACHE_SVC"

# --- Verificação ---------------------------------------------------------
sleep 3
echo
echo "==> Verificando serviços (qualquer código diferente de 000 = serviço no ar)"
check() { printf "   %-34s %s\n" "$1" "$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$2" || true)"; }
check "brapi      127.0.0.1:3000"  "http://127.0.0.1:3000/api/stocks"
check "extrato    127.0.0.1:5000"  "http://127.0.0.1:5000/api/analisar"
check "admin-api  127.0.0.1:5001"  "http://127.0.0.1:5001/api/admins"
check "ia         127.0.0.1:5002"  "http://127.0.0.1:5002/api/perguntar"
WEB_PREFIX="${APP_DIR#/var/www/html}"
check "proxy Apache /svc/ia/"      "http://127.0.0.1/svc/ia/api/perguntar"
check "bloqueio do .env (esperado 403/404)" "http://127.0.0.1${WEB_PREFIX}/.env"
echo
echo "Se algum serviço deu 000, veja o log:  sudo journalctl -u NOME-DO-SERVICO -n 50 --no-pager"
echo "Pronto."
