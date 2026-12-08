# Deploying Amanah to a Hostinger VPS (manual setup)

Step-by-step guide: one Ubuntu 24.04 server runs everything (Nginx, PHP 8.3, MySQL, Redis, Horizon, the scheduler).
At the end, GitHub Actions deploys every push to `main` automatically after CI is green.

**Before you start, replace these everywhere in this guide:**

| Placeholder | What it is |
|---|---|
| `example.com` | your domain |
| `SERVER_IP` | the VPS IP address (Hostinger panel → VPS → Overview) |
| `you@yourmail.com` | your email (for Let's Encrypt expiry notices) |

Commands in grey boxes are pasted **on the server** unless the step says "on your laptop".
Lines starting with `#` are comments; you can paste them too.

---

## 0. What to buy / prepare

1. **Hostinger VPS KVM 2** (2 vCPU, 8 GB RAM), OS **Ubuntu 24.04** (plain, no control panel), an **EU data centre**.
   Set a strong root password when ordering.
2. **The domain.**
3. **A free Cloudflare account** → "Add a site" → your domain → Free plan → Cloudflare shows two nameservers →
   put them in the domain's settings at the registrar (Hostinger: Domains → DNS / Nameservers → Change nameservers).
   Why: the wildcard SSL certificate (`*.example.com`) is renewed automatically through Cloudflare's API.
4. **Email sending service** (for verification emails, receipts, invitations): e.g. Resend, Brevo or Mailgun (all have
   free tiers). Add your domain there and add the DNS records (SPF/DKIM) it shows you **in Cloudflare**. Note the
   SMTP host, port, username and password.

---

## 1. DNS records (Cloudflare → your domain → DNS → Records)

| Type | Name | Content | Proxy status |
|---|---|---|---|
| A | `@` | `SERVER_IP` | **DNS only** (grey cloud) |
| A | `*` | `SERVER_IP` | **DNS only** (grey cloud) |

Grey cloud = traffic goes straight to your server. (The orange proxy can be turned on later; it needs trusted-proxy
settings in Laravel first.)

**Cloudflare API token** (for SSL): My Profile → API Tokens → Create Token → template "Edit zone DNS" →
Zone Resources: *Include → Specific zone → example.com* → Create. Copy the token (shown once).

---

## 2. First login and a safe user

On your laptop (PowerShell or WSL):

```bash
ssh root@SERVER_IP
```

On the server:

```bash
apt update && apt upgrade -y
timedatectl set-timezone UTC

# a normal user that owns and runs the app
adduser amanah                 # choose a password, Enter through the other questions
usermod -aG sudo amanah
```

**SSH key login** (on your laptop, WSL Ubuntu):

```bash
ls ~/.ssh/id_ed25519.pub || ssh-keygen -t ed25519      # Enter, Enter, Enter
ssh-copy-id amanah@SERVER_IP
ssh amanah@SERVER_IP                                     # must log in without the root password
```

Back on the server (as amanah, in that new login), turn off root and password logins:

```bash
sudo tee /etc/ssh/sshd_config.d/99-hardening.conf > /dev/null <<'EOF'
PermitRootLogin no
PasswordAuthentication no
EOF
sudo systemctl restart ssh
```

> Keep the current terminal open and test `ssh amanah@SERVER_IP` in a **new** terminal before closing it.

**Firewall:**

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full' 2>/dev/null || sudo ufw allow 80,443/tcp
sudo ufw --force enable
sudo ufw status
```

**Automatic security updates:**

```bash
sudo apt install -y unattended-upgrades
sudo dpkg-reconfigure -plow unattended-upgrades       # choose Yes
```

---

## 3. Install the software

```bash
# Nginx, PHP 8.3 (Ubuntu 24.04 ships it) + the extensions Amanah needs
sudo apt install -y nginx git unzip curl supervisor \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-redis php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath

# MySQL (8.0 from Ubuntu; the app is tested on 8.4, 8.0 is compatible) + Redis
sudo apt install -y mysql-server redis-server

# Composer
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer

# Node 22 (to build the CSS/JS)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs

# check
php -v && composer -V && node -v && mysql --version && redis-cli ping
```

`redis-cli ping` must answer `PONG`. Redis listens only on 127.0.0.1 by default — keep it that way.

**PHP settings** (logo/photo uploads, PDF receipts):

```bash
sudo sed -i 's/^upload_max_filesize.*/upload_max_filesize = 10M/; s/^post_max_size.*/post_max_size = 12M/; s/^memory_limit.*/memory_limit = 256M/' /etc/php/8.3/fpm/php.ini

# run PHP-FPM as the amanah user, so the app and the queue share file permissions
sudo sed -i 's/^user = www-data/user = amanah/; s/^group = www-data/group = amanah/' /etc/php/8.3/fpm/pool.d/www.conf
sudo systemctl restart php8.3-fpm
```

---

## 4. Database

```bash
sudo mysql
```

Inside MySQL (choose a long random password, keep it for `.env`):

```sql
CREATE DATABASE amanah CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'amanah'@'localhost' IDENTIFIED BY 'PUT-A-LONG-RANDOM-PASSWORD-HERE';
GRANT ALL PRIVILEGES ON amanah.* TO 'amanah'@'localhost';
-- backup:database runs mysqldump --single-transaction, which needs this:
GRANT PROCESS ON *.* TO 'amanah'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

Tip for a random password: `openssl rand -base64 24`.

---

## 5. Get the code

```bash
sudo mkdir -p /var/www/amanah
sudo chown amanah:amanah /var/www/amanah
cd /var/www/amanah
git clone https://github.com/mohammed-m-bakroon/saas-amanah.git .
```

(The repo is public, so no GitHub login is needed on the server.)

---

## 6. The production `.env`

```bash
cp .env.example .env
nano .env
```

Change these lines (leave the rest as they are):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com
TENANCY_CENTRAL_DOMAIN=example.com

LOG_STACK=daily
LOG_LEVEL=info

DB_HOST=127.0.0.1
DB_DATABASE=amanah
DB_USERNAME=amanah
DB_PASSWORD=the-password-from-step-4

SESSION_DOMAIN=.example.com
SESSION_SECURE_COOKIE=true

REDIS_HOST=127.0.0.1

MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp-host-from-your-mail-service
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="Amanah"

STRIPE_KEY=pk_test_...
STRIPE_SECRET=sk_test_...
STRIPE_WEBHOOK_SECRET=          # filled in step 11
STRIPE_CONNECT_WEBHOOK_SECRET=  # filled in step 11

SENTRY_LARAVEL_DSN=https://...  # same project as local, or a new "production" one
SENTRY_TRACES_SAMPLE_RATE=0.05
SENTRY_API_TOKEN=...
SENTRY_ORG=amanah-s0
SENTRY_PROJECT=php-laravel
```

Save: `Ctrl+O`, Enter, `Ctrl+X`. Then lock the file:

```bash
chmod 600 .env
```

> `BACKUP_DISK=backups` keeps the daily database backups **on the same server** for now. That protects against
> mistakes, not against losing the server. Later: an S3-type disk (Hetzner/Backblaze/Cloudflare R2) — see the end.

---

## 7. Install and build the app

```bash
cd /var/www/amanah
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan key:generate --force
php artisan migrate --force
php artisan storage:link
php artisan optimize          # caches config, routes, views, events
```

If `php artisan optimize` complains, fix `.env` and run `php artisan optimize:clear && php artisan optimize` again.

---

## 8. Wildcard SSL certificate (Let's Encrypt via Cloudflare)

```bash
sudo apt install -y certbot python3-certbot-dns-cloudflare

sudo mkdir -p /root/.secrets
sudo tee /root/.secrets/cloudflare.ini > /dev/null <<'EOF'
dns_cloudflare_api_token = PASTE-THE-CLOUDFLARE-TOKEN
EOF
sudo chmod 600 /root/.secrets/cloudflare.ini

sudo certbot certonly --dns-cloudflare \
  --dns-cloudflare-credentials /root/.secrets/cloudflare.ini \
  --dns-cloudflare-propagation-seconds 30 \
  -d example.com -d '*.example.com' \
  -m you@yourmail.com --agree-tos --no-eff-email \
  --deploy-hook 'systemctl reload nginx'
```

Certificates land in `/etc/letsencrypt/live/example.com/`. Renewal is automatic (`systemctl list-timers | grep certbot`);
test it with `sudo certbot renew --dry-run`.

---

## 9. Nginx

```bash
sudo tee /etc/nginx/sites-available/amanah > /dev/null <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name example.com *.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name example.com *.example.com;

    root /var/www/amanah/public;
    index index.php;
    charset utf-8;
    client_max_body_size 12M;

    ssl_certificate     /etc/letsencrypt/live/example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/example.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* { deny all; }

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;
}
EOF

sudo ln -sf /etc/nginx/sites-available/amanah /etc/nginx/sites-enabled/amanah
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

Open `https://example.com` — the welcome page must load with a padlock.
(Security headers incl. HSTS come from the app's `SecurityHeaders` middleware, not from Nginx.)

---

## 10. Horizon (queue) and the scheduler

**Horizon, kept alive by Supervisor:**

```bash
sudo tee /etc/supervisor/conf.d/horizon.conf > /dev/null <<'EOF'
[program:horizon]
process_name=%(program_name)s
command=php /var/www/amanah/artisan horizon
user=amanah
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/var/www/amanah/storage/logs/horizon.log
stopwaitsecs=3600
EOF

sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status          # horizon   RUNNING
```

**Scheduler** (backups 01:30, summaries, access check, exports prune, demo rebuild 04:00, Horizon snapshots):

```bash
(crontab -l 2>/dev/null; echo '* * * * * cd /var/www/amanah && php artisan schedule:run >> /dev/null 2>&1') | crontab -
crontab -l
```

---

## 11. Stripe (test mode)

1. Create the plans on Stripe once:

   ```bash
   cd /var/www/amanah && php artisan billing:sync-plans
   ```

2. Stripe Dashboard (test mode) → Developers → **Webhooks** → Add endpoint:
   - **Endpoint 1 — subscriptions** (Listen to: *Your account*)
     URL `https://example.com/stripe/webhook`, events:
     `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`,
     `customer.updated`, `customer.deleted`, `payment_method.automatically_updated`,
     `invoice.payment_action_required`, `invoice.payment_succeeded`, `invoice.payment_failed`
     → copy its **Signing secret** into `.env` as `STRIPE_WEBHOOK_SECRET`.
   - **Endpoint 2 — donations** (Listen to: *Connected accounts*)
     URL `https://example.com/stripe/connect/webhook`, events:
     `account.updated`, `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
     `invoice.paid`, `customer.subscription.deleted`
     → copy its signing secret into `.env` as `STRIPE_CONNECT_WEBHOOK_SECRET`.
3. Settings → Billing → **Customer portal** → save once (test mode), as you did locally.
4. Settings → Connect → branding / redirect: add `https://example.com` if Stripe asks for allowed domains.
5. Reload the config:

   ```bash
   php artisan optimize && php artisan horizon:terminate
   ```

---

## 12. First data and final checks

```bash
cd /var/www/amanah

# demo charity (also rebuilt every night at 04:00)
php artisan demo:seed

# your Super Admin: first register a normal account at https://example.com/register and verify the email, then:
php artisan platform:admin your-admin-email@yourmail.com
```

**Click through:**

- [ ] `https://example.com` loads, `https://demo.example.com` shows Al-Noor, "Try the demo" on `/login` works
- [ ] register a test charity → verification email arrives → onboarding → dashboard on `https://name.example.com`
- [ ] `/admin` (Super Admin) loads; `/admin/health` shows Horizon running and no problems after the first night
- [ ] `https://example.com/horizon` opens for the Super Admin only
- [ ] billing: choose a plan with card `4242 4242 4242 4242` → status becomes active (webhook worked)
- [ ] payments: connect Stripe for the test charity → publish a campaign → donate → receipt email with PDF
- [ ] `php artisan sentry:test` → the event shows in Sentry
- [ ] next morning: `ls storage/app/backups` has a `.sql.gz`

**Logs when something fails:** `tail -n 50 storage/logs/laravel-*.log`, `sudo tail -n 50 /var/log/nginx/error.log`,
`tail -n 50 storage/logs/horizon.log`.

---

## 13. The deploy script (used by hand now, by GitHub Actions later)

Kept **outside** the repo, so `git reset` never rewrites the script while it runs.

```bash
tee /home/amanah/deploy.sh > /dev/null <<'EOF'
#!/usr/bin/env bash
# Usage: deploy.sh [commit-sha]   (default: latest origin/main)
set -euo pipefail
cd /var/www/amanah

TARGET="${1:-origin/main}"
echo "==> Deploying $TARGET"

php artisan down --retry=15 || true
trap 'php artisan up' EXIT

git fetch --quiet origin main
git reset --hard "$TARGET"

composer install --no-dev --optimize-autoloader --no-interaction --no-progress
npm ci --no-audit --no-fund
npm run build

php artisan migrate --force
php artisan optimize
php artisan horizon:terminate     # Supervisor starts it again with the new code

echo "==> Done: $(git log -1 --oneline)"
EOF
chmod +x /home/amanah/deploy.sh

# try it
/home/amanah/deploy.sh
```

PHP's OPcache re-reads changed files on its own (default settings), so no PHP-FPM restart is needed.

---

## 14. CI/CD with GitHub Actions (after the server works)

Flow: push/merge to `main` → **CI** (Pint, PHPStan, Pest) → only if green → **Deploy** job SSHes into the server and
runs `deploy.sh <the exact commit CI tested>`.

**a) A key just for GitHub** (on the server, as amanah):

```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_deploy -N '' -C 'github-actions-deploy'
cat ~/.ssh/github_deploy.pub >> ~/.ssh/authorized_keys
cat ~/.ssh/github_deploy          # the PRIVATE key → GitHub secret below, then:
rm ~/.ssh/github_deploy           # don't keep the private key on the server
ssh-keyscan -t ed25519 localhost 2>/dev/null | sed "s/^localhost/SERVER_IP/"   # → DEPLOY_KNOWN_HOSTS
```

**b) GitHub secrets** — repo → Settings → Environments → New environment `production` → Add secrets:

| Secret | Value |
|---|---|
| `DEPLOY_HOST` | `SERVER_IP` |
| `DEPLOY_USER` | `amanah` |
| `DEPLOY_SSH_KEY` | the whole private key (including the BEGIN/END lines) |
| `DEPLOY_KNOWN_HOSTS` | the `ssh-keyscan` line |

(Optional, in the same environment: "Required reviewers" = you → every deploy waits for your click.)

**c) The workflow** — new file `.github/workflows/deploy.yml` (added on a branch + PR like any change):

```yaml
name: Deploy

on:
  workflow_run:
    workflows: [CI]
    types: [completed]
    branches: [main]
  workflow_dispatch:          # "Run workflow" button for a manual deploy

concurrency:
  group: deploy-production
  cancel-in-progress: false   # never stop a deploy halfway

jobs:
  deploy:
    name: Deploy to production
    if: >-
      github.event_name == 'workflow_dispatch' ||
      (github.event.workflow_run.conclusion == 'success' && github.event.workflow_run.event == 'push')
    runs-on: ubuntu-latest
    environment: production
    timeout-minutes: 15

    steps:
      - name: Set up SSH
        run: |
          install -m 700 -d ~/.ssh
          echo "${{ secrets.DEPLOY_SSH_KEY }}" > ~/.ssh/id_ed25519
          chmod 600 ~/.ssh/id_ed25519
          echo "${{ secrets.DEPLOY_KNOWN_HOSTS }}" > ~/.ssh/known_hosts

      - name: Deploy
        env:
          SHA: ${{ github.event.workflow_run.head_sha || github.sha }}
        run: ssh "${{ secrets.DEPLOY_USER }}@${{ secrets.DEPLOY_HOST }}" "/home/amanah/deploy.sh $SHA"
```

**d) Test:** merge any small PR → Actions tab: CI runs, then "Deploy" → its log ends with `==> Done: <commit>`.

---

## Later (not needed for day one)

- **Off-server backups:** create an S3-compatible bucket (Cloudflare R2 / Backblaze B2 / Hetzner Object Storage), add
  an `s3` disk's keys to `.env` (`AWS_*`, `AWS_ENDPOINT`), set `BACKUP_DISK=s3`.
  (`league/flysystem-aws-s3-v3` is needed — a new package, decide first.)
- **Cloudflare proxy (orange cloud):** needs Laravel's trusted proxies set to Cloudflare's IP ranges first.
- **Live Stripe:** live keys, live webhooks with new secrets, and Stripe's business verification.
- **Hostinger snapshots:** the panel can snapshot the whole VPS — take one after this setup works.
