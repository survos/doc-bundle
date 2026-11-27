# DocBundle

Generates documentation for a Symfony project. Its primary use today is producing
**agent-friendly Markdown** references — one file per command/entity/workflow, meant to be
read by an AI agent (or a human) without scanning the codebase. It also takes screenshots with
headless Chrome (a gallery page plus one-off captures), and has an older Sphinx/RST build command
(see the note at the end).

## Installation

```bash
composer require survos/doc-bundle
```

## Configuration

All optional. Each section's `include` list names command/workflow namespaces or exact
names to document; an empty list means "document everything".

```yaml
# config/packages/survos_doc.yaml
survos_doc:
    console:
        include: []   # e.g. ['app', 'doctrine:migrations:migrate'] to limit doc:commands
```

## Commands

### `doc:commands`

Writes one Markdown file per console command (arguments, options, synopsis, help text) plus
an index, filtered by `survos_doc.console.include`. Standard Symfony global options
(`--verbose`, `--env`, etc.) are omitted from the output.

```bash
bin/console doc:commands --output-dir=docs/command
```

### `doc:entities`

Writes one Markdown file per Doctrine entity (fields, types, nullability, relations, and
field-bundle metadata — description, group, API/Meilisearch flags — when present), plus an
index with a Mermaid ER diagram of the whole schema.

```bash
bin/console doc:entities --output-dir=docs/entity
```

### `doc:workflows`

Writes one Markdown file per registered Symfony Workflow/state machine: an inline Mermaid
diagram (renders on GitHub, diffs cleanly as text), a co-located high-resolution `.svg`, the
places/transitions tables, and — when app listeners are subscribed to the workflow's events —
their PHP source inline.

```bash
bin/console doc:workflows [name] --output-dir=docs/workflow --svg
```

Requires `symfony/workflow`; renders nothing (but doesn't error) if no workflows are
registered. The `.svg` output additionally requires graphviz's `dot` binary. `survos/state-bundle`
enriches the diagrams with Survos place/transition metadata when installed.

### Screenshots

Headless Chrome through [chrome-php/chrome](https://github.com/chrome-php/chrome), which speaks the DevTools
protocol from PHP: no Node server and no chromedriver to keep in step with Chrome. It uses the installed Google Chrome
or Chromium (`CHROME_PATH`, or `survos_doc.chrome_binary`, to pick another). One browser stays open for a whole run.
`.wip` hosts go through the Symfony local proxy. Relative paths resolve against this checkout's Symfony local server,
else `DEFAULT_URI`. The app's profiler is off for these requests, so no debug toolbar appears in the picture.

Mark the pages that document the app:

```php
use Survos\DocBundle\Attribute\Screenshot;

#[Route('/{slug}', name: 'app_show')]
#[Screenshot('show', params: ['slug' => 'chijal'], caption: 'A collection', wait: '.custom-list-content')]
#[Screenshot('show-artists', params: ['slug' => 'chijal'], click: ['#tab-artists'], caption: 'Artists tab')]
public function show(string $slug): Response
```

Options: `params` (route parameters), `caption`, `wait` (CSS selector), `click` (selectors clicked in order),
`width`/`height` (viewport, default 1440×900), `fullPage` (default true), `delay` (ms) and `format` (png, jpg, webp).
Only GET routes are taken.

```bash
bin/console doc:screenshots           # every #[Screenshot]
bin/console doc:screenshots home      # just these names
bin/console doc:screenshots --list    # what would be taken, with URLs
```

Images and `screenshots.json` go to `survos_doc.screenshot_dir` (`public/screenshots`), and the gallery is at the
`survos_doc_screenshots` route (`/doc/screenshots`). Override `templates/bundles/SurvosDocBundle/screenshots.html.twig`
to restyle it.

For one page, `doc:screenshot` takes an absolute URL or a path on this app:

```bash
bin/console doc:screenshot /admin admin.png --wait=.card
bin/console doc:screenshot https://example.wip home.jpg --viewport --width=1280
```

In code, inject `Survos\DocBundle\Screenshot\Screenshotter`. `capture($url, $file, $options)` returns the size and
the page's HTTP status.

## Sphinx/RST generation — `doc:build` (not currently active)

The bundle also has a `doc:build` command ("Compile .rst.twig files") for rendering `.rst.twig`
templates into Sphinx source, historically used with `rst_h()` (a Twig function this bundle
provides for RST section headers) plus a local Sphinx toolchain:

```bash
sudo apt-get install python3-sphinx
pipx install sphinx_rtd_theme
pipx install sphinx_fontawesome

# templates/docs/index.rst.twig, tutorial.rst.twig, etc.
bin/console doc:build
cd docs && make html
```

**This path needs further testing before relying on it.** Its own test
(`tests/BuildDocsCommandTest.php`) currently fails against the installed Symfony Console
version (`Application::add()` no longer exists), and the test's own success-message assertion
no longer matches the command's actual output string — so it's been out of sync with the rest
of the bundle for a while. Treat `doc:build` as unmaintained until someone re-verifies it end
to end.
