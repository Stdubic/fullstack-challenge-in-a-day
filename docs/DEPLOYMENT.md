# Deployment Guide

This guide covers deploying the Trading Platform to various environments.

---

## Table of Contents

- [Prerequisites](#prerequisites)
- [Environment Configuration](#environment-configuration)
- [Docker Deployment](#docker-deployment)
- [Manual Deployment](#manual-deployment)
- [Production Checklist](#production-checklist)
- [Monitoring](#monitoring)
- [Troubleshooting](#troubleshooting)

---

## Prerequisites

### Server Requirements

| Component | Minimum | Recommended |
|-----------|---------|-------------|
| CPU | 2 cores | 4+ cores |
| RAM | 2 GB | 4+ GB |
| Storage | 20 GB SSD | 50+ GB SSD |
| PHP | 8.2 | 8.3 |
| MySQL | 8.0 | 8.0+ |
| Redis | 7.0 | 7.0+ |
| Node.js | 18 | 20+ |

### Required Services

- **Pusher Account**: For real-time WebSocket communication
- **SMTP Server**: For email notifications (optional)
- **SSL Certificate**: For HTTPS (required for production)

---

## Environment Configuration

### Essential Environment Variables

```env
# Application
APP_NAME="Trading Platform"
APP_ENV=production
APP_KEY=base64:...  # Generate with: php artisan key:generate
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=trading_platform
DB_USERNAME=trading_user
DB_PASSWORD=secure_password_here

# Redis (for cache, sessions, queue)
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

# Cache & Session
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

# Pusher (Real-time)
BROADCAST_CONNECTION=pusher
PUSHER_APP_ID=your_app_id
PUSHER_APP_KEY=your_app_key
PUSHER_APP_SECRET=your_app_secret
PUSHER_APP_CLUSTER=your_cluster

# Frontend needs these
VITE_PUSHER_APP_KEY="${PUSHER_APP_KEY}"
VITE_PUSHER_APP_CLUSTER="${PUSHER_APP_CLUSTER}"

# Logging
LOG_CHANNEL=daily
LOG_LEVEL=warning
```

### Pusher Configuration

1. Create account at [pusher.com](https://pusher.com)
2. Create a new Channels app
3. Copy credentials to `.env`
4. Enable client events if needed

---

## Docker Deployment

### Quick Start

```bash
# Clone repository
git clone https://github.com/Stdubic/assessment-vs.git
cd assessment-vs

# Copy environment file
cp .env.example .env

# Update .env with production values
nano .env

# Start services
docker-compose up -d

# Run setup
docker-compose exec app composer install --no-dev --optimize-autoloader
docker-compose exec app php artisan key:generate
docker-compose exec app php artisan migrate --force
docker-compose exec app npm install
docker-compose exec app npm run build

# Optimize Laravel
docker-compose exec app php artisan config:cache
docker-compose exec app php artisan route:cache
docker-compose exec app php artisan view:cache
```

### Docker Services

| Service | Port | Description |
|---------|------|-------------|
| nginx | 8080 | Web server |
| app | - | PHP-FPM application |
| db | 3306 | MySQL database |
| redis | 6379 | Cache/Queue/Sessions |
| queue | - | Queue worker |

### Docker Compose Override

For production, create `docker-compose.override.yml`:

```yaml
version: '3.8'

services:
  app:
    environment:
      - APP_ENV=production
      - APP_DEBUG=false
    restart: always

  nginx:
    restart: always
    labels:
      - "traefik.enable=true"
      - "traefik.http.routers.trading.rule=Host(`trading.example.com`)"
      - "traefik.http.routers.trading.tls.certresolver=letsencrypt"

  db:
    restart: always
    volumes:
      - db_data:/var/lib/mysql
    environment:
      - MYSQL_ROOT_PASSWORD=strong_root_password
      - MYSQL_PASSWORD=strong_user_password

  queue:
    restart: always
    command: php artisan queue:work --tries=3 --timeout=90
```

### Scaling with Docker

```bash
# Scale queue workers
docker-compose up -d --scale queue=3

# Monitor logs
docker-compose logs -f app queue
```

---

## Manual Deployment

### 1. Server Setup

```bash
# Update system
sudo apt update && sudo apt upgrade -y

# Install PHP 8.3
sudo apt install php8.3 php8.3-fpm php8.3-mysql php8.3-redis \
    php8.3-mbstring php8.3-xml php8.3-curl php8.3-bcmath -y

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Install Node.js 20
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install nodejs -y

# Install MySQL
sudo apt install mysql-server -y
sudo mysql_secure_installation

# Install Redis
sudo apt install redis-server -y
sudo systemctl enable redis-server

# Install Nginx
sudo apt install nginx -y
```

### 2. Application Setup

```bash
# Create application directory
sudo mkdir -p /var/www/trading-platform
sudo chown $USER:www-data /var/www/trading-platform

# Clone repository
git clone https://github.com/Stdubic/assessment-vs.git /var/www/trading-platform
cd /var/www/trading-platform

# Install dependencies
composer install --no-dev --optimize-autoloader
npm install
npm run build

# Set permissions
sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache

# Setup environment
cp .env.example .env
php artisan key:generate

# Edit .env with production values
nano .env
```

### 3. Database Setup

```bash
# Create database and user
sudo mysql -e "CREATE DATABASE trading_platform;"
sudo mysql -e "CREATE USER 'trading'@'localhost' IDENTIFIED BY 'your_password';"
sudo mysql -e "GRANT ALL ON trading_platform.* TO 'trading'@'localhost';"
sudo mysql -e "FLUSH PRIVILEGES;"

# Run migrations
php artisan migrate --force
```

### 4. Nginx Configuration

Create `/etc/nginx/sites-available/trading-platform`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name your-domain.com;
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name your-domain.com;

    root /var/www/trading-platform/public;
    index index.php;

    # SSL Configuration
    ssl_certificate /etc/letsencrypt/live/your-domain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/your-domain.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-RSA-AES128-GCM-SHA256;
    ssl_prefer_server_ciphers off;

    # Security headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;

    # Gzip compression
    gzip on;
    gzip_types text/plain text/css application/json application/javascript;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Enable the site:

```bash
sudo ln -s /etc/nginx/sites-available/trading-platform /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

### 5. SSL Certificate (Let's Encrypt)

```bash
sudo apt install certbot python3-certbot-nginx -y
sudo certbot --nginx -d your-domain.com
```

### 6. Queue Worker (Supervisor)

Create `/etc/supervisor/conf.d/trading-platform-worker.conf`:

```ini
[program:trading-platform-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/trading-platform/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/trading-platform/storage/logs/worker.log
stopwaitsecs=3600
```

Start supervisor:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start trading-platform-worker:*
```

### 7. Laravel Optimization

```bash
cd /var/www/trading-platform

# Cache configuration
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Optimize autoloader
composer dump-autoload --optimize
```

---

## Production Checklist

### Security

- [ ] `APP_DEBUG=false`
- [ ] `APP_ENV=production`
- [ ] Strong database passwords
- [ ] SSL/TLS enabled
- [ ] Firewall configured (UFW)
- [ ] Rate limiting enabled
- [ ] CORS properly configured

### Performance

- [ ] PHP OPcache enabled
- [ ] Redis for cache/sessions/queue
- [ ] Database indexes optimized
- [ ] Gzip compression enabled
- [ ] Static assets served by Nginx
- [ ] Laravel config/route cached

### Monitoring

- [ ] Error logging configured
- [ ] Queue monitoring enabled
- [ ] Health checks in place
- [ ] Backup strategy defined

### Deployment

- [ ] Zero-downtime deployment script
- [ ] Rollback procedure documented
- [ ] Database migration strategy
- [ ] Asset versioning (cache busting)

---

## Monitoring

### Laravel Horizon (Optional)

For advanced queue monitoring, install Laravel Horizon:

```bash
composer require laravel/horizon
php artisan horizon:install
php artisan migrate
```

### Health Check Endpoint

Add to `routes/web.php`:

```php
Route::get('/health', function () {
    return response()->json([
        'status' => 'healthy',
        'database' => DB::connection()->getPdo() ? 'connected' : 'error',
        'cache' => Cache::has('health') || Cache::put('health', true, 60) ? 'working' : 'error',
        'queue' => Queue::size() !== null ? 'working' : 'error',
    ]);
});
```

### Log Monitoring

```bash
# Watch Laravel logs
tail -f storage/logs/laravel.log

# Watch Nginx access logs
tail -f /var/log/nginx/access.log

# Watch queue worker logs
tail -f storage/logs/worker.log
```

### Uptime Monitoring

Recommended services:
- UptimeRobot (free tier available)
- Pingdom
- AWS CloudWatch

---

## Troubleshooting

### Common Issues

#### 500 Internal Server Error

```bash
# Check Laravel logs
tail -n 100 storage/logs/laravel.log

# Check permissions
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache

# Clear caches
php artisan cache:clear
php artisan config:clear
php artisan view:clear
```

#### Database Connection Issues

```bash
# Test connection
php artisan tinker
>>> DB::connection()->getPdo()

# Check credentials in .env
# Check MySQL is running
sudo systemctl status mysql
```

#### Queue Not Processing

```bash
# Check supervisor status
sudo supervisorctl status

# Restart workers
sudo supervisorctl restart trading-platform-worker:*

# Check queue
php artisan queue:work --once
```

#### Pusher Not Working

1. Verify credentials in `.env`
2. Check `VITE_PUSHER_*` variables
3. Verify app allows client events
4. Check browser console for errors
5. Test with Pusher debug console

#### Asset Loading Issues (Vite)

```bash
# Rebuild assets
npm run build

# Clear view cache
php artisan view:clear

# Check public/build/manifest.json exists
```

### Rollback Procedure

```bash
# If deployment fails, rollback
cd /var/www/trading-platform
git reset --hard HEAD~1
composer install --no-dev
php artisan migrate:rollback
php artisan config:cache
sudo supervisorctl restart trading-platform-worker:*
```

---

## Backup Strategy

### Database Backups

```bash
# Daily backup script (/usr/local/bin/backup-trading-db.sh)
#!/bin/bash
DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR=/var/backups/trading-platform
mkdir -p $BACKUP_DIR
mysqldump -u trading -p'password' trading_platform | gzip > $BACKUP_DIR/db_$DATE.sql.gz
find $BACKUP_DIR -mtime +7 -delete  # Keep 7 days
```

Add to crontab:

```cron
0 2 * * * /usr/local/bin/backup-trading-db.sh
```

### Application Backups

```bash
# Backup application files
tar -czf /var/backups/trading-platform/app_$(date +%Y%m%d).tar.gz \
    --exclude='node_modules' \
    --exclude='vendor' \
    /var/www/trading-platform
```

---

## Zero-Downtime Deployment

Create `/usr/local/bin/deploy-trading.sh`:

```bash
#!/bin/bash
set -e

APP_DIR=/var/www/trading-platform
RELEASE_DIR=/var/www/releases/$(date +%Y%m%d%H%M%S)

# Clone to new release directory
git clone https://github.com/Stdubic/assessment-vs.git $RELEASE_DIR

# Link shared files
ln -s /var/www/shared/.env $RELEASE_DIR/.env
ln -s /var/www/shared/storage $RELEASE_DIR/storage

# Install dependencies
cd $RELEASE_DIR
composer install --no-dev --optimize-autoloader
npm install
npm run build

# Run migrations
php artisan migrate --force

# Optimize
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Swap symlink (atomic operation)
ln -sfn $RELEASE_DIR /var/www/trading-platform

# Restart services
sudo supervisorctl restart trading-platform-worker:*
sudo php-fpm -reload

# Cleanup old releases (keep last 5)
ls -dt /var/www/releases/* | tail -n +6 | xargs rm -rf

echo "Deployment complete!"
```

Make executable:

```bash
sudo chmod +x /usr/local/bin/deploy-trading.sh
```

