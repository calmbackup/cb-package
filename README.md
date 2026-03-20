# CalmBackup

Zero-knowledge encrypted backups for PHP applications. Your data is encrypted on your server before it leaves — we store only an opaque blob we can't read.

Works with **any PHP application**. Laravel gets artisan commands as a bonus.

## Install

```bash
composer require calmbackup/backup
```

## Setup

### Any PHP app

```bash
vendor/bin/calmbackup init
```

### Laravel

```bash
php artisan backup:install
```

Both wizards will:
- Validate your API key
- Generate your encryption key locally (never sent to us)
- Configure your database connection
- Save a recovery key file

## Usage

### Run a backup

```bash
# Laravel
php artisan backup:run

# Any PHP app
vendor/bin/calmbackup run
```

### Schedule daily backups

**Laravel:** Automatic — the service provider registers a daily backup at 02:00.

**Any PHP app:** Add to crontab:
```
0 2 * * * cd /path/to/project && vendor/bin/calmbackup run >> /dev/null 2>&1
```

### List backups

```bash
php artisan backup:list          # Laravel
vendor/bin/calmbackup list-backups   # Any PHP
```

### Restore

```bash
php artisan backup:restore       # Laravel
vendor/bin/calmbackup restore    # Any PHP
```

### Status check

```bash
php artisan backup:status        # Laravel
vendor/bin/calmbackup status     # Any PHP
```

## Supported databases

- MySQL
- PostgreSQL
- SQLite

## How it works

1. Dumps your database using native tools (`mysqldump`, `pg_dump`, `sqlite3`)
2. Archives the dump + optional directories into `.tar.gz`
3. Encrypts with AES-256-GCM using your key
4. Uploads the encrypted blob via presigned URL (direct to storage, never through our servers)
5. Confirms the upload with the CalmBackup API

We never see your encryption key. We can't decrypt your backups. That's the point.

## Requirements

- PHP 8.2+
- ext-openssl, ext-curl, ext-phar
- Database CLI tools in PATH (`mysqldump`/`mysql`, `pg_dump`/`pg_restore`, or `sqlite3`)

## License

MIT
