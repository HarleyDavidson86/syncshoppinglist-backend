# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

Minimal plain-PHP (>= 8.1) REST API backend for the "Einkaufsliste" Android app. No framework, no Composer, no build step, no test suite, no linter. Data is stored in a JSON file. The API contract (paths, `API-Key` header, response shapes, status codes) is consumed by the Android app – keep it backward compatible.

## Running locally

```sh
cp config.example.php config.php   # then set api_key (>= 32 chars): php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
php -S localhost:8080 index.php    # PHP_CLI_SERVER_WORKERS=8 for parallel requests
curl -H "API-Key: $KEY" http://localhost:8080/api/v1/shoppingitems
```

Syntax-check with `php -l <file>`. More example requests in README.md.

## Architecture

- `index.php` — front controller: security headers, loads config (`SHOPPINGLIST_API_KEY` env var wins over `config.php`, which returns an array), refuses to serve if the key is < 32 chars, checks `$_SERVER['HTTP_API_KEY']` with `hash_equals`, matches `^/api/v1/shoppingitems(/{id})?$` and dispatches via `match`. `respond()` is `never` (echoes JSON and exits). Request body is validated in `readName()`; unexpected exceptions become a generic 500 and go to `error_log`.
- `ItemStore.php` — all persistence. Every method runs inside `transaction()`, which holds `flock` on the data file (shared for reads, exclusive for writes) and re-reads/re-writes the whole JSON list. A corrupt file throws rather than being treated as empty, so it is never overwritten. Keep all file access going through `transaction()`.
- `.htaccess` (+ `data/.htaccess`) — deployment under Apache at `/api`: rewrites *every* request (including existing files) to `index.php` and denies direct access to any other file, so `data/*.json` and `config.php` are never served.
- `config.php` is gitignored (template: `config.example.php`); optional `data_file` key lets the data live outside the web root.

Item shape: `{ "id": int, "name": string, "createDatetime": "Y-m-d H:i:s" }`. `name` is the only client-supplied field: must be a string, control characters are replaced by a space, then trimmed, 1–255 bytes. New ids are `max(id) + 1`.
