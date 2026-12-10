# artman/social-links-bundle

Ordered profile links of the site owner — Instagram, Behance, ArtStation, a personal website… — for the footer,
the contacts page and `sameAs` in JSON-LD. Not to be confused with `artman/social-publishing-bundle`, which
publishes posts through platform APIs: this bundle only stores and renders links.

- `SocialLink` entity (table `social_link`): URL, optional platform (empty — detected from the host), optional
  label (empty — platform name, or the host for a website), position, visibility.
- `SocialPlatform` enum: the catalogue (brand name, hosts, icon). Mastodon has no fixed host and must be chosen.
- `SocialLinkService`: `visible()` (cached per request), `add()`, `save()`, `remove()`, `move()`.
- Twig: `social_links()` → `list<SocialLinkView>`, `social_icon(link|platform, class)` → inline SVG (`currentColor`).

Admin UI is left to the application (e.g. a thin EasyAdmin CRUD controller over `SocialLink`).

## Icons

Brand icons are path data from [Simple Icons](https://simpleicons.org) 16.39.0 (CC0 1.0,
`resources/icons/LICENSE-simple-icons.md`), inlined in `src/Platform/SocialIcons.php`. To add or update a platform,
copy the `d` attribute of `icons/<slug>.svg` from the `simple-icons` npm package. Brands removed from Simple Icons
(e.g. LinkedIn) fall back to a generic link icon.

## Tests

    composer install && vendor/bin/phpunit
