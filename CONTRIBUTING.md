# Contributing to EngineScript Site Optimizer

Thank you for considering a contribution to EngineScript Site Optimizer. This guide keeps development, code quality, and review expectations aligned with this plugin.

## Code of Conduct

This project follows the [WordPress Community Code of Conduct](https://make.wordpress.org/handbook/community-code-of-conduct/). By participating, you are expected to uphold this code.

## Development Environment

### Requirements

- **PHP**: 8.3 or higher
- **WordPress**: 7.0 or higher
- **Composer**: For dependency management and quality tools
- **Git**: For version control

### Setup

1. Fork the repository on GitHub.
2. Clone your fork locally:

   ```bash
   git clone https://github.com/YOUR-USERNAME/enginescript-site-optimizer.git
   cd enginescript-site-optimizer
   ```

3. Install dependencies:

   ```bash
   composer install
   npm ci
   ```

   `composer.lock` and `package-lock.json` are tracked, so your machine and CI install the same versions of the development tools. Composer resolves them for PHP 8.3 (`config.platform` in `composer.json`).

4. Create a feature branch:

   ```bash
   git checkout -b feature/your-feature-name
   ```

## Coding Standards

This project follows [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/) for PHP, HTML, and accessibility.

The plugin ships no JavaScript and no CSS. Its settings screen is rendered by PHP through the WordPress Settings API. If a change needs a script or a stylesheet, open an issue first. The browser tests in `tests/e2e/` are JavaScript; `npm run lint:js` checks them with the WordPress JavaScript coding standards.

### Key Principles

1. **Security First**: Validate and sanitize input, escape output, protect forms with nonces, and check capabilities before privileged actions.
2. **Performance**: Use WordPress option caching, avoid unnecessary database work, and do nothing on a request that an option does not apply to.
3. **Internationalization**: Mark user-facing strings with WordPress i18n functions and use the `enginescript-site-optimizer` text domain.
4. **Accessibility**: Use semantic markup and preserve keyboard and screen reader behavior in admin UI changes.

## Code Quality Tools

Run the main checks before submitting a pull request:

```bash
composer run phpcs
composer run phpstan
composer run phpmd
composer run psalm
composer test
```

`composer run check-all` runs these checks, Psalm's taint analysis, and the unit tests in one go. PHPStan runs at level `max` and Psalm at error level 1, with no baseline.

For Markdown and the browser tests' JavaScript:

```bash
npm run lint:md
npm run lint:js
npm run lint:biome
```

### Test Layers

- **Unit tests** (`tests/unit`, run by `composer test`): PHPUnit tests that run without WordPress. `tests/bootstrap.php` defines stand-ins for the WordPress functions the plugin calls.
- **WordPress integration tests**: the compatibility workflow writes this suite on the runner and runs it against real WordPress versions, on a single site and on multisite. It is not kept in the repository.
- **End-to-end tests** (`tests/e2e`): browser tests of the settings screen and the tools in Chromium, Firefox, and WebKit, and database checks, on a disposable WordPress site with MariaDB in Docker. The compatibility workflow runs them on every push and pull request; `tests/e2e/README.md` explains how to run them locally.
- **Mutation tests**: Infection changes the shipped PHP one piece at a time and runs the unit tests: a change that no test notices marks a gap. `composer mutation:changed` covers the lines your branch changes; `composer mutation` covers everything and takes about 8 minutes. Run `composer mutation:changed` before you open a pull request that changes the plugin's PHP, and add a test for each gap it shows, or say in the pull request why it is harmless. They run locally only, not in CI, and the PHP ones need Docker: they run in a container on a copy of the repository, because changed code can write or delete at a wrong path.

## File Structure

```text
enginescript-site-optimizer/
|-- enginescript-site-optimizer.php     # Main plugin file
|-- uninstall.php                       # Removes the plugin's settings on uninstall
|-- includes/                           # Plugin PHP functions
|   |-- data/disposable-domains.txt     # Disposable mail domains (CC0), for the Users tab
|   |-- data/software-support.json      # Support dates (MIT), for the Software Support page
|   |-- bootstrap.php                   # Hook registration
|   |-- options.php                     # Option defaults, retrieval, and validation
|   |-- admin.php                       # Settings page and Settings API registration
|   `-- frontend.php                    # Front-end optimization callbacks
|-- languages/                          # Translation template
|   `-- enginescript-site-optimizer.pot
|-- tests/
|   |-- bootstrap.php                   # WordPress stand-ins for the unit tests
|   `-- unit/                           # PHPUnit unit tests
|-- stubs/                              # Static-analysis stubs
|-- README.md                           # Project documentation
|-- readme.txt                          # Plugin readme; the only readme in the release package
|-- CHANGELOG.md                        # Version history
|-- CONTRIBUTING.md                     # This file
|-- SECURITY.md                         # Security policy
|-- LICENSE                             # GPL license
|-- composer.json                       # PHP dependencies and check scripts
|-- phpcs-wordpress.xml                 # PHPCS configuration (composer phpcs, CI)
|-- phpcs.xml                           # The part Codacy can run, generated from phpcs-wordpress.xml
|-- phpstan.neon                        # PHPStan configuration
|-- phpmd.xml                           # PHPMD configuration (Codacy reads it with PHPMD 2)
|-- phpmd-extra.xml                     # PHPMD 3 rules (composer phpmd and CI pass both files)
|-- biome.json                          # Biome lint rules (npm run lint:biome, CI, Codacy)
|-- eslint.wordpress.config.mjs         # ESLint configuration (npm run lint:js, CI)
|-- eslint.config.mjs                   # Its settings without the WordPress standards, for Codacy
|-- .pylintrc                           # Pylint checks for .github/scripts (CI, Codacy)
|-- bandit.yml                          # Bandit settings for .github/scripts (CI, Codacy)
|-- psalm.xml                           # Psalm configuration
|-- phpunit.xml                         # PHPUnit configuration
|-- .distignore                         # Files left out of the release package
`-- .github/                            # GitHub workflows and templates
```

The release package holds the main plugin file, `uninstall.php`, `readme.txt`, `LICENSE`, `includes/`, and `languages/`. When you add a top-level file or directory, add it to `.distignore` and `.gitattributes` unless it must ship; `.github/scripts/check-plugin-package.py` fails when the package lists disagree.

Codacy reads `phpcs.xml`, `phpmd.xml`, and `eslint.config.mjs`, but it installs no WordPress coding standards, no PHPCSExtra, no WordPress ESLint package, and only PHPMD 2. Keep those files to what Codacy installs; the full configurations add the rest. After changing `phpcs-wordpress.xml`, or updating their packages, regenerate the Codacy copies with `python .github/scripts/codacy-configs.py phpcs`. CI fails when they are out of date. Codacy also reads `biome.json`, `.pylintrc`, and `bandit.yml`, and CI runs Biome (`npm run lint:biome`), Pylint, and Bandit with the same files, so a pull request gets every check Codacy runs before Codacy does.

## Making Changes

### Before You Start

1. Check existing [issues](https://github.com/EngineScript/enginescript-site-optimizer/issues) and [pull requests](https://github.com/EngineScript/enginescript-site-optimizer/pulls).
2. Create an issue for significant behavior changes.
3. Follow the existing code patterns in the relevant `includes/` file.

### Code Requirements

- **Input validation**: Validate all user input before use.
- **Output escaping**: Use `esc_html()`, `esc_attr()`, `esc_url()`, or another context-appropriate escaping function.
- **Sanitization**: Use WordPress sanitizers such as `sanitize_text_field()`, `sanitize_textarea_field()`, and `absint()`.
- **Nonce verification**: Use WordPress nonces for forms and state-changing requests. The settings form relies on the Settings API for this.
- **Capability checks**: Verify permissions with `current_user_can()`.
- **PHPDoc**: Add `@param`, `@return`, and `@since` tags for new functions.

### Example Function

```php
/**
 * Example function with proper documentation.
 *
 * @since 2.2.0
 * @param string $input User input to process.
 * @return string Sanitized output.
 */
function es_optimizer_example_function( string $input ): string {
    if ( ! current_user_can( 'manage_options' ) ) {
        return '';
    }

    $sanitized = sanitize_text_field( $input );

    return esc_html( $sanitized );
}
```

### Testing

1. **Manual testing**:

   - Test with WordPress 7.0 or higher.
   - Test with PHP 8.3 or higher.
   - Verify the settings screen at **Settings > Site Optimizer**.
   - Turn each option on and off and check the page source of the front end for its effect.
   - Save a preconnect list and a DNS prefetch list, including a line that must be rejected, and check the notice and the printed resource hints.
   - On multisite, check that each site keeps its own settings.

2. **Automated testing**:

   - Run PHPCS for coding standards.
   - Run PHPStan and Psalm for static analysis.
   - Run PHPMD for code quality checks.
   - The compatibility workflow on GitHub runs all of these, the unit tests, the WordPress integration tests, and the end-to-end tests, on every push and pull request.

## Submitting Changes

### Pull Request Process

1. Create a feature branch:

   ```bash
   git checkout -b feature/description-of-change
   ```

2. Make your changes:

   - Follow WordPress coding standards.
   - Add or update tests where useful.
   - Update documentation when behavior changes.

3. Run checks:

   ```bash
   composer run check-all
   ```

4. Commit your changes:

   ```bash
   git add .
   git commit -m "fix: update optimization behavior"
   ```

5. Push and open a pull request:

   ```bash
   git push origin feature/description-of-change
   ```

### Commit Message Format

Use [Conventional Commits](https://conventionalcommits.org/):

- `feat:` New features
- `fix:` Bug fixes
- `docs:` Documentation changes
- `style:` Code style changes
- `refactor:` Code refactoring
- `test:` Test additions or changes
- `chore:` Maintenance tasks

## Pull Request Checklist

- [ ] Code follows WordPress coding standards
- [ ] New functions have useful PHPDoc
- [ ] Security best practices are implemented
- [ ] PHPCS, PHPStan, PHPMD, and Psalm checks pass
- [ ] Manual testing is complete
- [ ] Documentation is updated if needed
- [ ] CHANGELOG.md and readme.txt are updated if behavior changes

## Version Management

When releasing new versions, update these files:

- `enginescript-site-optimizer.php` plugin header and the `ES_SITE_OPTIMIZER_VERSION` constant
- `README.md`, including the version badge
- `readme.txt` stable tag and changelog
- `CHANGELOG.md`
- `languages/enginescript-site-optimizer.pot`

This project follows [Semantic Versioning](https://semver.org/):

- **MAJOR**: Breaking changes
- **MINOR**: New features
- **PATCH**: Bug fixes

## Translation Template

Use the literal `enginescript-site-optimizer` text domain for user-facing strings. Add translator comments for placeholders, use numbered placeholders when there is more than one, and escape translated text for its output context.

The translation template, `languages/enginescript-site-optimizer.pot`, is generated locally and committed; no workflow regenerates it. Before committing a change to a shipped PHP or JavaScript file, run this from the repository root with WP-CLI's `i18n` command available:

```bash
composer make-pot
```

The script scans the shipped PHP and JavaScript files and names the GitHub issue tracker as the template's bug report address. When only the creation date would change, it puts the committed template back, so it is safe to run every time. Review message text, source references, translator notes, and plural forms in the generated diff, and commit the template with the change. A POT is a translation template; it does not provide a translated interface.

## Support Channels

- **Issues**: [GitHub Issues](https://github.com/EngineScript/enginescript-site-optimizer/issues)
- **Security**: Report security issues privately through the [vulnerability report form](https://github.com/EngineScript/enginescript-site-optimizer/security/advisories/new); see [SECURITY.md](SECURITY.md)

## Resources

- [WordPress Plugin Handbook](https://developer.wordpress.org/plugins/)
- [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
- [WordPress Security Guidelines](https://developer.wordpress.org/plugins/security/)
- [OWASP Top 10](https://owasp.org/www-project-top-ten/)
- [PHP_CodeSniffer](https://github.com/squizlabs/PHP_CodeSniffer)
- [PHPStan](https://phpstan.org/)
- [WordPress Plugin Check](https://wordpress.org/plugins/plugin-check/)

## License

By contributing to EngineScript Site Optimizer, you agree that your contributions will be licensed under [GPL-3.0-or-later](LICENSE).

## Updating the disposable-domain list

`includes/data/disposable-domains.txt` is the list from
[disposable-email-domains](https://github.com/disposable-email-domains/disposable-email-domains),
which is dedicated to the public domain (CC0). The Disposable Domain List
workflow downloads it on the 2nd of each month (or when started by hand from
the Actions tab), checks it with `.github/scripts/check-disposable-domains.py`,
and opens or updates a pull request when it changed. The check refuses a line
that is not a domain name, a list under 1,000 domains or more than 10% shorter
than the shipped one, and any provider from
`es_optimizer_users_common_providers()`. Look over the added domains before you
merge.

To run the same update locally:

```bash
curl -sSfL -o /tmp/disposable.txt https://raw.githubusercontent.com/disposable-email-domains/disposable-email-domains/main/disposable_email_blocklist.conf
python3 .github/scripts/check-disposable-domains.py /tmp/disposable.txt --write
```

## Updating the support dates

`includes/data/software-support.json` holds the dates on which the support of
server software ends, from [endoflife.date](https://endoflife.date/) (MIT
License; the file carries its notice). The Software Support Dates workflow
downloads them on the 3rd of each month (or when started by hand from the
Actions tab), builds the list with `.github/scripts/update-software-support.py`,
and opens or updates a pull request that names each release whose dates
changed. The script refuses an answer in another format, a value that is not a
date, and a list that lost more than 10% of the releases of a product. Look over
the changed dates before you merge: a wrong one tells users that supported
software is out of support, or the other way round.

To run the same update locally:

```bash
mkdir /tmp/support
python3 .github/scripts/update-software-support.py --products | while read -r product; do
  curl -sSfL -o "/tmp/support/$product.json" "https://endoflife.date/api/v1/products/$product/"
done
python3 .github/scripts/update-software-support.py /tmp/support --write
```

A new product also needs a line in `es_optimizer_support_read_server()` or one of
the other readers in `includes/support.php`, and its name in `PRODUCTS` in the
script.
