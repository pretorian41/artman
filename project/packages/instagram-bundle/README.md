# artman/instagram-bundle

Instagram integration for `artman/social-publishing-bundle` (Instagram API with Instagram Login,
Business/Creator professional account).

- An "Instagram" checkbox and fields in the entity form:
  - photos (only with an aspect ratio from 4:5 to 1.91:1);
  - cover;
  - caption and hashtags. Empty fields fall back to the entity's title, description and tags.
- 1 photo — a regular post, 2–10 — a carousel.
- A published post cannot be edited (a Content Publishing API limitation): after the entity changes,
  the core marks the publication as "Old version on the platform".
- The media container is stored as a checkpoint. A retry does not create it again, and a container in
  the PUBLISHED status forbids republishing (protection against a duplicate after a worker crash).

```php
// config/bundles.php
Artman\Instagram\InstagramBundle::class => ['all' => true],
```

```yaml
# config/packages/instagram.yaml
instagram:
    app_id: '%env(INSTAGRAM_APP_ID)%'
    app_secret: '%env(INSTAGRAM_APP_SECRET)%'
    graph_version: v24.0
```

Messenger transport `social_instagram` and worker `messenger:consume social_instagram`.
Redirect URI in the Meta dashboard: `https://<domain>/admin/social-account/instagram/callback` (an application page).

Tests: `composer install && vendor/bin/phpunit`.
