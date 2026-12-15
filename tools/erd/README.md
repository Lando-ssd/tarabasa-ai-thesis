# TaraBasa AI: the ERD tool

This draws the entity relationship diagram (ERD) from the real migrations, so the picture cannot drift from the
database. The manuscript ERD went stale before (`docs/HISTORY.md` notes it lacked `consent_records` and `learner_photos`),
which is why it is built by a tool and not drawn by hand.

## Run it

From the repository folder, in PowerShell:

```powershell
$env:PHP = "F:\php\php.exe"
node tools/erd/build.cjs --since "5593673:21 Nov 2026, the defense deck ERD" --since "a5010e2:20 Oct 2026, the manuscript ERD v2" --png
```

- `--since <commit>:<label>` can be repeated. It builds the database as it was at that commit and lists what is new.
  The first one is also used to tint new tables and columns green in the "changes" picture.
- `--png` also writes a PNG of each picture. It needs Microsoft Edge (set `EDGE` to the path of `msedge.exe` if it is
  not in the usual place).
- `--out <folder>` changes where the files go. The default is `docs/database-reference/erd`.

It needs `node`, `php` and `git`. Nothing is installed and nothing is downloaded.

## What it does to your data

Nothing. The migrations run on a throw-away SQLite file in the temp folder (`DB_DATABASE` is set for that one run).
The tool checks that `database/database.sqlite` was not touched and stops if it was.

## What it writes

| File | What it is |
|---|---|
| `TaraBasa-ERD-keys-only.svg` / `.png` | All tables, with only the keys. Good for a page of the manuscript. |
| `TaraBasa-ERD-all-columns.svg` / `.png` | All tables, every column. Good for an appendix or a big screen. SVG stays sharp when zoomed. |
| `TaraBasa-ERD-all-columns-changes.svg` / `.png` | The same, with new tables (NEW) and new columns tinted green. |
| `TaraBasa-ERD-page.html` | One page with the diagram, what changed, and a table of every column. Opens by double clicking. |

## When you add a table

`model.cjs` has two lists that must know about it: `GROUP_OF` (which area it belongs to, which sets its colour) and
`DESC` (one line of plain words). `layout2.cjs` has `COLUMNS` (where the table sits on the page). The tool stops with a
clear message if a table is missing from either list. A link by number only (no database key) goes in `LOGICAL`.

## Files

- `build.cjs` runs everything. `dump_schema.php` reads the keys out of the scratch database.
- `model.cjs` turns the schema, the migration files and the old schemas into one model.
- `layout2.cjs` places the tables in columns and routes the lines around the boxes. `render.cjs` draws the SVG.
- `page.cjs` writes the one page version.

## What an ERD cannot show

Rules kept in code (one grade per class, non readers and readers never sharing a class, the school year states) do not
appear in a diagram of storage. The live site uses TiDB, built by the same migrations; the tool reads the SQLite copy,
not the live database.
