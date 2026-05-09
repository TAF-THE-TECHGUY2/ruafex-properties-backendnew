# EC2 Production Setup

This guide is for deploying the Laravel API and admin workspace in this repo to AWS EC2.

## Recommended Starting Point

- Production starter: `t4g.medium`
- Production with more headroom: `m7g.large`
- OS: Amazon Linux 2023
- PHP: 8.3
- Web server: `nginx`
- App runtime: `php-fpm`
- Queue worker: `systemd`
- Database: Amazon RDS MySQL
- File storage:
  - Phase 1: local `public` disk on encrypted EBS
  - Phase 2: move uploads to S3 after a small storage refactor

Use Graviton instances only if all dependencies you install on the box support ARM64. This app's PHP and Node stack are fine on ARM64.

## Target Architecture

- Route 53 DNS
- ACM certificate
- Application Load Balancer
- 1 or 2 EC2 app instances
- RDS MySQL in private subnets
- S3 for backups and future uploads
- CloudWatch logs and alarms
- Systems Manager Session Manager instead of public SSH

Minimum safe production shape:

- 1 x `t4g.medium`
- 60 GB gp3 encrypted EBS
- 1 x RDS MySQL `db.t4g.small` or `db.t4g.medium`
- ALB with HTTPS

Better production shape:

- 2 x `t4g.medium` in an Auto Scaling Group across 2 AZs
- RDS Multi-AZ
- Redis later if queue volume grows

## Security Groups

### ALB security group

- Allow `80` from `0.0.0.0/0`
- Allow `443` from `0.0.0.0/0`

### EC2 security group

- Allow `80` from the ALB security group
- Do not expose `22` publicly if you are using Session Manager

### RDS security group

- Allow `3306` from the EC2 security group only

## Instance Launch Checklist

1. Create an IAM role for the instance with:
   - `AmazonSSMManagedInstanceCore`
   - CloudWatch agent permissions
   - S3 access if you will use S3 later
2. Launch an Amazon Linux 2023 ARM64 instance.
3. Require IMDSv2 on the instance.
4. Put the instance in a private subnet if you have an ALB.
5. Attach an encrypted gp3 EBS volume.
6. Register the instance in an ALB target group.

## Packages To Install

Install:

- `nginx`
- `php8.3`
- `php8.3-fpm`
- `php8.3-cli`
- `php8.3-mysqlnd`
- `php8.3-mbstring`
- `php8.3-xml`
- `php8.3-curl`
- `php8.3-intl`
- `php8.3-bcmath`
- `php8.3-zip`
- `php8.3-gd`
- `git`
- `unzip`
- `composer`
- `nodejs` 22 LTS

If you use Amazon Linux 2023, install the exact package names available in the distro repositories. Package names can differ slightly from Ubuntu.

## App Directory Layout

Suggested layout:

```text
/var/www/raufex/admin-platform
```

Suggested Linux user:

```text
deploy
```

`nginx` should serve:

```text
/var/www/raufex/admin-platform/public
```

## Environment Variables

This app expects these production values at minimum:

```dotenv
APP_NAME="Raulfex Admin"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.your-domain.com

DB_CONNECTION=mysql
DB_HOST=your-rds-endpoint
DB_PORT=3306
DB_DATABASE=admin_platform
DB_USERNAME=your_db_user
DB_PASSWORD=your_db_password

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_DOMAIN=.your-domain.com

CACHE_STORE=database
QUEUE_CONNECTION=database

FILESYSTEM_DISK=local

MAIL_MAILER=mailgun
MAIL_FROM_ADDRESS=noreply@mg.your-domain.com
MAIL_FROM_NAME="Raulfex Admin"
MAILGUN_DOMAIN=mg.your-domain.com
MAILGUN_SECRET=replace_me
MAILGUN_ENDPOINT=api.mailgun.net

LEASING_SUPPORT_EMAIL=leasing@your-domain.com
LEASING_SUPPORT_NAME="Raulfex Leasing"

FRONTEND_URLS=https://admin.your-domain.com,https://www.your-domain.com
PUBLIC_SITE_URL=https://www.your-domain.com
```

### Important file-storage note

Right now this app writes uploaded files to `Storage::disk('public')` in a few places. In the current codebase, the `public` disk is local storage under `storage/app/public`, not S3.

That means you have two production options:

1. Ship now with local disk on EBS and back it up.
2. Refactor the `public` disk to S3 before launch.

For the quickest stable launch, use encrypted EBS first and plan the S3 move next.

## First Deploy

From the app directory:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Then fix writable permissions:

```bash
sudo chown -R nginx:nginx storage bootstrap/cache
sudo chmod -R ug+rwx storage bootstrap/cache
```

Adjust the Linux user and group if your box uses a different web user.

## Queue Worker

This app uses `QUEUE_CONNECTION=database` by default. Run a persistent worker in production.

Install the provided systemd unit:

```bash
sudo cp deploy/systemd/raufex-queue.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now raufex-queue.service
```

## Scheduler

Install the provided scheduler service and timer:

```bash
sudo cp deploy/systemd/raufex-scheduler.service /etc/systemd/system/
sudo cp deploy/systemd/raufex-scheduler.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now raufex-scheduler.timer
```

## Nginx

Copy the provided site config and adjust the server name:

```bash
sudo cp deploy/nginx/raufex-admin.conf /etc/nginx/conf.d/raufex-admin.conf
sudo nginx -t
sudo systemctl reload nginx
```

If you are terminating TLS at the ALB, the instance can listen on plain HTTP port `80`.

## Deploy Workflow

For each deploy:

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
```

## Production Readiness Checklist

- `APP_ENV=production`
- `APP_DEBUG=false`
- HTTPS enabled on the ALB
- RDS automated backups enabled
- CloudWatch alarms for CPU, memory, disk, 5xx, and unhealthy targets
- Session Manager access working
- Database backups tested
- Mailgun domain verified
- Queue worker running
- Scheduler timer running
- `storage` and `bootstrap/cache` writable
- `php artisan migrate --force` completes cleanly

## Recommended Next Improvements

After the first production launch, the next two improvements should be:

1. Move upload and billing proof storage from local `public` disk to S3.
2. Move cache and queues from `database` to Redis if traffic or job volume grows.
