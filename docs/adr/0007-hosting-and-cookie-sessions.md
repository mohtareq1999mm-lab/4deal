# 0007 Hosting and cookie sessions

Status: accepted (D1)

## Decision
The web frontend runs on Vercel. The backend is a separate server under the same registrable domain (for example `app.<domain>` and `api.<domain>`). CORS allows only the frontend origin, with credentials. The refresh cookie is `httpOnly`, `Secure`, `SameSite=Lax`, with its path limited to the refresh endpoints. Trusted proxies are configured so IP limits see the real client.

## Consequences
Vercel preview URLs (`*.vercel.app`) are cross-site, so previews need a custom subdomain for the cookie to work.

## Rejected
A native app; one shared server.
