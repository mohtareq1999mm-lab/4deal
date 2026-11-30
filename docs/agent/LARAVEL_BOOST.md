# Laravel Boost

Installed: `laravel/boost` 2.10.4 (dev). It is a dev tool that gives AI agents project context. It is not `laravel/mcp`, which builds MCP servers inside your own app.

## MCP server

Started by `php artisan boost:mcp` through `.mcp.json`, `opencode.json` and `.junie/mcp/mcp.json`. All three point at PHP 8.4. If it fails with `CONNECTION_CLOSED`, check `php -v` first: the app needs PHP 8.4 or newer.

## Tools

`search-docs` (version-specific docs), `database-schema`, `database-query` (read only), `database-connections`, `last-error`, `read-log-entries`, `browser-logs`, `get-absolute-url`, `tinker`.

## Rules

- Search docs before using an API that depends on the Laravel version.
- Read the schema before writing migrations or queries.
- Use `get-absolute-url` before sharing a URL.
- If the MCP server is down, fall back to Artisan (`php artisan route:list`, `config:show`) and the installed package source.
- `CLAUDE.md` and `AGENTS.md` contain a Boost-generated block. `boost:update` can overwrite it, so keep our rules outside it.
