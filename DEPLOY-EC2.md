# Atualizar o AFDE no AWS EC2

Guia para substituir a versão antiga hospedada no EC2 por esta versão, com todas as APIs funcionando.
Os comandos assumem **Ubuntu** e o projeto em **`/var/www/html`**. Se o seu estiver em outra pasta
(ex.: `/var/www/html/PTCC-EducacaoFinanceira`), troque o caminho em todos os comandos.
Diferenças do Amazon Linux estão marcadas com **(AL)**.

---

## 1. Por que as APIs não funcionavam no servidor

| Problema | Onde | Correção |
|---|---|---|
| O navegador chamava `http://localhost:3000` e `http://127.0.0.1:5000/5001`. No navegador do visitante, *localhost é o computador dele*, não o EC2 — então nada respondia. | `JS/calculadora-brapi.js`, `front-end/analisador.php`, `suporte-ia/chatbot-widget.php`, `admin/administradores.php`, `admin/usuarios-comuns.php` | Agora o navegador chama o próprio site em `/svc/...` e o Apache repassa para os serviços internos (`deploy/apache-afde.conf`). |
| Chatbot (`suporte-ia`) e analisador de extrato usavam **a mesma porta 5000** — só um subia. | `suporte-ia/app_md.py` | Chatbot foi para a porta **5002**. |
| As APIs Python/Node só rodavam se você abrisse o terminal e deixasse aberto. | — | Serviços `systemd` que sobem sozinhos e reiniciam em caso de erro (`deploy/systemd/`). |
| Atrás do proxy, o limite de 10 req/min valeria para o **site inteiro** (todo mundo vem de 127.0.0.1). | `app_md.py`, `analise-de-extrato/app.py` | `ProxyFix` usa o IP real do visitante. |
| Login com Google: cookie `SameSite=Strict` faz a sessão se perder na volta do Google ("Não foi possível validar..."); faltava carregar o `vendor/autoload.php`; biblioteca `google/apiclient` v1 (2016) não é compatível com PHP 8; link errado na tela de cadastro. | `back-end/seguranca.php`, `back-end/google-callback.php`, `composer.json`, `front-end/cadastro.php` | `SameSite=Lax`, autoload automático, `google/apiclient ^2.15`, credenciais pelo `.env`, link corrigido. |
| Cloudinary lia só `C:\xampp\cloudinary.env` (caminho do Windows). | `community/back-end/upload.php` | Também lê `CLOUDINARY_*` do `.env` do projeto. |
| O arquivo se chamava `htaccess` (sem ponto) → **o `.env` e o dump `.sql` podiam ser baixados pelo navegador**. | raiz | `.htaccess` real + bloqueio também na config do Apache; uploads não executam PHP. |
| Faltavam as dependências Python do chatbot e do analisador (`google-genai`, `pandas`, `pdfplumber`). | — | `deploy/requirements-servidor.txt`. |

Portas internas (ficam só dentro do servidor, **não** abra no Security Group):

| Serviço | Porta | Caminho público |
|---|---|---|
| Cotações brapi (Node) | 3000 | `/svc/brapi/` |
| Analisador de extrato (Flask) | 5000 | `/svc/extrato/` |
| API admin (Flask) | 5001 | `/svc/admin/` |
| Chatbot suporte-ia (Flask) | 5002 | `/svc/ia/` |

---

## 2. Backup (antes de mexer em qualquer coisa)

Conecte no servidor (`ssh -i sua-chave.pem ubuntu@IP-DO-EC2`; **(AL)** usuário `ec2-user`) e rode:

```bash
mkdir -p ~/backup
sudo tar czf ~/backup/site_$(date +%F).tar.gz -C /var/www html
sudo mysqldump -u root -p educacaofinanceira > ~/backup/banco_$(date +%F).sql
```

Guarde também uma cópia do seu `.env` atual: `sudo cp /var/www/html/.env ~/backup/env_antigo`.

---

## 3. Instalar o que falta no servidor (só na primeira vez)

```bash
sudo apt update
sudo apt install -y php-mysql php-curl php-gd php-mbstring php-xml php-zip unzip composer python3-venv python3-pip curl rsync
# Node 20 (Express 5 exige Node 18 ou mais novo)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs
node -v
```

**(AL)** `sudo dnf install -y php-mysqlnd php-gd php-mbstring php-xml php-pdo nodejs python3-pip rsync` e instale o Composer pelo site oficial (getcomposer.org/download).

Limite de upload da comunidade (vídeos até 100 MB): edite o `php.ini` do Apache
(`ls /etc/php/*/apache2/php.ini`) e ajuste:

```ini
upload_max_filesize = 100M
post_max_size = 128M
```

---

## 4. Enviar o código novo

### Opção A — pelo arquivo .zip (recomendada se você subiu assim da primeira vez)

No **seu computador** (PowerShell, na pasta do zip):

```bash
scp -i sua-chave.pem PTCC-EducacaoFinanceira-ec2.zip ubuntu@IP-DO-EC2:/tmp/
```

No **servidor**:

```bash
cd /tmp && rm -rf afde-novo && unzip -q PTCC-EducacaoFinanceira-ec2.zip -d afde-novo
sudo rsync -a \
  --exclude '.env' --exclude 'vendor/' --exclude 'node_modules/' \
  --exclude 'uploads/*/' \
  /tmp/afde-novo/PTCC-EducacaoFinanceira/ /var/www/html/
```

O `rsync` **não apaga** o seu `.env` nem as fotos/vídeos que os usuários já enviaram.

### Opção B — pelo Git

Commite e dê push no seu PC; depois, no servidor: `cd /var/www/html && sudo git pull`.

---

## 5. Atualizar o `.env` do servidor

Abra o `.env` que **já existe** no servidor e acrescente as chaves novas (modelo completo em `.env.example`):

```bash
sudo nano /var/www/html/.env
```

Confira principalmente:

- `DB_PORT=3306` — no EC2 o MySQL normalmente está na 3306 (no XAMPP era 3307).
- `REQUIRE_HTTPS=0` se você acessa por `http://IP...`. Com `1` sem certificado, o site entra em loop de redirecionamento.
- `GOOGLE_API_KEY` (Gemini — chatbot e analisador), `BRAPI_API_KEY` (sem ela o serviço de cotações não sobe), `ADMIN_API_SECRET` (gere com `openssl rand -hex 32`).
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URL`, `ASAAS_*`, `PLUGGY_*`, `CLOUDINARY_*`.

Se algum valor tiver `;`, `#`, `=` ou espaços, coloque entre aspas: `DB_PASS="minha;senha"`.

---

## 6. Rodar o script de atualização

```bash
cd /var/www/html
sudo bash deploy/atualizar.sh
```

Ele faz tudo de uma vez: `composer install`, `npm ci`, cria o ambiente Python em `/opt/afde-venv`,
ajusta permissões das pastas de upload, instala/reinicia os 4 serviços, configura o proxy no Apache e
testa tudo. No final você verá algo assim:

```
brapi      127.0.0.1:3000   200
extrato    127.0.0.1:5000   405   ← normal (a rota só aceita POST)
admin-api  127.0.0.1:5001   401   ← normal (precisa de token)
ia         127.0.0.1:5002   405   ← normal
proxy Apache /svc/ia/       405
bloqueio do .env            403   ← o .env está protegido
```

`000` significa que o serviço não subiu: veja o motivo com `sudo journalctl -u afde-ia -n 50 --no-pager`
(troque `afde-ia` por `afde-brapi`, `afde-extrato` ou `afde-admin-api`).

Sempre que atualizar o código de novo, basta repetir os passos 4 e 6.

---

## 7. Banco de dados

O código cria sozinho a maior parte das colunas/tabelas novas (patente, XP, banner, Arena,
comunidade, Open Finance, tentativas de login) ao abrir as páginas. Se ainda faltar alguma tabela
(erro de "tabela não existe" no log do Apache):

- **Se o banco do servidor só tem dados de teste:** recrie a partir do dump novo.
  ```bash
  sudo mysql -u root -p -e "DROP DATABASE educacaofinanceira; CREATE DATABASE educacaofinanceira CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
  sudo mysql -u root -p educacaofinanceira < /var/www/html/educacaofinanceira.sql
  ```
- **Se quer manter os usuários e dados atuais:** importe ignorando o que já existe (o backup do passo 2 te protege):
  ```bash
  sudo mysql -u root -p --force educacaofinanceira < /var/www/html/educacaofinanceira.sql 2> ~/erros_import.log
  ```
  Erros "already exists" / "Duplicate" no log são esperados. Atenção: o dump contém um usuário de
  teste (id 12); se ele não existir no servidor, será criado.

O usuário MySQL do `.env` precisa de permissão `CREATE` e `ALTER` no banco, porque o sistema
cria colunas automaticamente.

---

## 8. Configurações fora do servidor

- **Security Group (AWS):** deixe abertas só 22 (SSH, de preferência só para o seu IP), 80 e 443.
  Não abra 3000, 5000, 5001, 5002 nem 3306.
- **Google Cloud Console → Credenciais → seu cliente OAuth:** em *URIs de redirecionamento autorizados*
  adicione exatamente o valor de `GOOGLE_REDIRECT_URL` (ex.: `https://seudominio.com/back-end/google-callback.php`).
  O Google só aceita `https` (ou `localhost`), então o login com Google exige domínio + certificado.
- **Asaas:** webhook apontando para `https://seudominio.com/asaas-pagamento/webhooks-asaas.php` com o mesmo `ASAAS_WEBHOOK_TOKEN`.
- **Pluggy:** em produção, troque `includeSandbox: true` para `false` em `front-end/carteira.php` quando não precisar mais das contas de teste.

### HTTPS (se você tem domínio apontando para o EC2)

```bash
sudo apt install -y certbot python3-certbot-apache
sudo certbot --apache -d seudominio.com
```

Depois coloque `REQUIRE_HTTPS=1` no `.env`.

---

## 9. Problemas comuns

| Sintoma | Causa provável |
|---|---|
| Chatbot: "Não foi possível conectar à API" | Serviço `afde-ia` parado ou proxy não ativo. `sudo systemctl status afde-ia` e `sudo apache2ctl -M \| grep proxy`. |
| Chatbot/analisador: "Não foi possível gerar a resposta agora" | `GOOGLE_API_KEY` inválida/sem cota. Veja `sudo journalctl -u afde-ia -n 50`. |
| Calculadora: "Lista indisponível" | `BRAPI_API_KEY` ausente ou inválida (`journalctl -u afde-brapi`). |
| Admin: "Defina ADMIN_API_SECRET" | Falta a chave no `.env`; rode `sudo systemctl restart afde-admin-api` depois de adicionar. |
| Mudou o `.env` e nada mudou | Reinicie os serviços: `sudo systemctl restart afde-brapi afde-extrato afde-admin-api afde-ia`. |
| Erro 500 em todas as páginas | Veja `sudo tail -n 50 /var/log/apache2/error.log` (**(AL)** `/var/log/httpd/error_log`). Geralmente é `DB_PORT`/senha do banco. |
| Página em branco no login com Google | Rode `composer install` na raiz do projeto e confira as variáveis `GOOGLE_*`. |
