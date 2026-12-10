# artman/pinterest-bundle

Pinterest integration (API v5) for `artman/social-publishing-bundle`.

- A "Pinterest" checkbox and fields in the entity form:
  - board (the account's boards, cached for 10 min);
  - photos;
  - title and description. Empty fields fall back to the entity's title and description.
- A separate Pin for each selected photo (nothing selected — only the cover). Every Pin links to the entity's page.
- Pins are editable (`PATCH /pins/{id}`): changing the entity's title or description updates already published Pins.
  A Pin's photo cannot be changed, so deselecting a photo cancels its not yet published Pin.

```php
// config/bundles.php
Artman\Pinterest\PinterestBundle::class => ['all' => true],
```

```yaml
# config/packages/pinterest.yaml
pinterest:
    app_id: '%env(PINTEREST_APP_ID)%'
    app_secret: '%env(PINTEREST_APP_SECRET)%'
    api_base: https://api.pinterest.com/v5   # Trial access: https://api-sandbox.pinterest.com/v5
```

Messenger transport `social_pinterest` and worker `messenger:consume social_pinterest`.
Redirect URI: `https://<domain>/admin/social-account/pinterest/callback`.

Tests: `composer install && vendor/bin/phpunit`.
