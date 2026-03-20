# Publishing to Packagist

## One-time setup (do once)

### 1. GitHub repo

Already at: https://github.com/calmbackup/cb-package

### 2. Register on Packagist

1. Go to https://packagist.org and create an account
2. Click "Submit" and paste: `https://github.com/calmbackup/cb-package`
3. Packagist reads composer.json and lists the package as `calmbackup/backup`

### 3. Set up auto-update webhook

On GitHub:
1. Go to repo Settings → Webhooks → Add webhook
2. Payload URL: `https://packagist.org/api/github?username=YOUR_PACKAGIST_USERNAME`
3. Content type: `application/json`
4. Secret: your Packagist API token (from https://packagist.org/profile → API Token)
5. Events: "Just the push event"

Now every `git push --tags` auto-updates Packagist.

## Releasing a new version

```bash
bin/release patch   # 1.0.0 → 1.0.1
bin/release minor   # 1.0.1 → 1.1.0
bin/release major   # 1.1.0 → 2.0.0
```

The script:
1. Runs the test suite (aborts if tests fail)
2. Checks working tree is clean
3. Bumps version in `src/Version.php`
4. Commits the version bump
5. Creates a git tag `vX.Y.Z`

Then push:

```bash
git push origin master --tags
```

Packagist picks up the new tag automatically via the webhook.

## First release

Tag v1.0.0 manually for the initial release:

```bash
git tag -a v1.0.0 -m "Initial release"
git push origin master --tags
```
