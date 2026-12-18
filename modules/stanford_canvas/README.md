# Stanford Canvas

Drupal Canvas with a headless front end, for every site on the platform. Each
site picks its own front end, and that front end supplies the site's
components. Two sites can use entirely different front ends and components.

## What the module does

- Maps Canvas's block HTML format to the site's `stanford_html` format.
- Adds the menu link field widget and token to Canvas pages, for URL aliases
  that follow the menu, as on basic pages.
- Lets content entity reference props reference every node bundle.
- Gives a front end's content entity reference props a default data
  dependency (the node title) when they have none. The front end SDK doesn't
  send the `dataDependencies` in `component.yml` to Drupal, and Canvas needs
  them to sync a component with such a prop.
- Moves the front end's components into one component library folder, and
  hides library folders that hold none of them.
- Allows basic auth on the routes a front end uses to fetch content.

## Per-site configuration

The profile installs these, and its `config_ignore` settings keep config
imports from changing them, so they belong to each site:

| Config | Set by |
|---|---|
| `canvas_headless.settings` | The site's front end URL, at Canvas's headless frontends page. The component list is written by the sync. |
| `canvas.js_component.*`, `canvas.component.*` | Canvas, when the editor syncs with the front end or when Drupal adds blocks, menus or views. |
| `canvas.folder.*` | Canvas and this module. |
| `stanford_canvas.settings:frontend_folder` | The library folder for the front end's components (`drush cset stanford_canvas.settings frontend_folder "Name"`). |

The profile's `config/sync` doesn't contain any front end's components. A new
site has none until its front end is configured and the editor syncs.

## What a front end provides

- The Canvas headless SDK endpoints: `/api/canvas/components` (component
  metadata), `/api/draft` and `/api/disable-draft` (draft preview).
- A component directory: one directory per component, named after its
  `machineName`, with a `component.yml` and the implementation.
- A renderer for the Canvas page tree, for published pages and draft previews.
- A content entity reference prop receives `{__type, __url, title}` for each
  referenced node. Anything else the component needs, it loads from Drupal
  itself.

Components with the same `machineName` from a different front end replace the
stored ones. Canvas keeps the old component versions for existing pages, but
their saved values may not fit the new props.
