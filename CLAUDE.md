# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

Minimal plain-PHP (>= 8.1) REST API backend for the "Einkaufsliste" Flutter app (Android; possibly Web later). No framework, no Composer, no build step, no test suite, no linter. Data is stored in a JSON file. The API contract (paths, `API-Key` header, response shapes, status codes) is consumed by the app – keep it backward compatible. There are no CORS headers yet, so a Web build of the app on another origin cannot call the API until they are added.

## Running locally

```sh
cp config.example.php config.php   # then set api_key (>= 32 chars): php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
php -S localhost:8080 index.php    # PHP_CLI_SERVER_WORKERS=8 for parallel requests
curl -H "API-Key: $KEY" http://localhost:8080/api/v1/shoppingitems
```

Syntax-check with `php -l <file>`. More example requests in README.md.

## Architecture

- `index.php` — front controller: security headers, loads config (`SHOPPINGLIST_API_KEY` env var wins over `config.php`, which returns an array), refuses to serve if the key is < 32 chars, checks `$_SERVER['HTTP_API_KEY']` with `hash_equals`, strips the install directory (`dirname(SCRIPT_NAME)`) from the path if it is followed by `/api/`, matches `^/api/v1/shoppingitems(/{id})?$` and dispatches via `match`. So the API works both installed as `/api` (app base URL `https://host`) and in any subdirectory such as `/einkaufsliste` (base URL `https://host/einkaufsliste`); the app appends `/api/v1/...` to its base URL. `respond()` is `never` (echoes JSON and exits). Request body is read by `readBody()` and validated in `validName()` / `validChanges()` (PUT); unexpected exceptions become a generic 500 and go to `error_log`.
- `ItemStore.php` — all persistence. Every method runs inside `transaction()`, which holds `flock` on the data file (shared for reads, exclusive for writes) and re-reads/re-writes the whole JSON list. A corrupt file throws rather than being treated as empty, so it is never overwritten. Keep all file access going through `transaction()`. It also drops items checked more than 24 h ago (`withoutExpired()`): reads only hide them, the next write removes them from the file. There is no cron job.
- `.htaccess` (+ `data/.htaccess`) — Apache deployment in any directory (no `RewriteBase`): rewrites *every* request (including existing files) to `index.php` and denies direct access to any other file, so `data/*.json` and `config.php` are never served. Apache checks access *before* `.htaccess` rewrites, so the `FilesMatch` deny must only match names containing a dot – a pattern matching API path segments (`api`, `v1`, ids) turns every API call into a 403.
- Deployment is a manual upload (SFTP, no shell access) of `.htaccess`, `index.php`, `ItemStore.php`, `config.php`, `data/.htaccess`.
- `config.php` is gitignored (template: `config.example.php`); optional `data_file` key lets the data live outside the web root.

Item shape: `{ "id": int, "name": string, "createDatetime": "Y-m-d H:i:s", "checkedDatetime": "Y-m-d H:i:s" | null }`. Clients send `name` and, in PUT only, the optional boolean `checked`; the server sets `checkedDatetime` from it, and checking again keeps the first time. Reopening (`checked: false` on a checked item) moves the item to the end of the list, which the app shows on top. PUT leaves fields that are not sent unchanged (app 1.0.0 sends only `name`). `name` must be a string, control characters are replaced by a space, then trimmed, 1–255 bytes. New ids are `max(id) + 1`.
