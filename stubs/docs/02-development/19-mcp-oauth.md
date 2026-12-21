# MCP Server and OAuth Sign-in

How this application lets AI apps (Claude, ChatGPT, Grok, Gemini) connect to its MCP server, and what
must be true in the app, on the server and in DNS for that to work.

This is the Kickoff standard. Bring an older app up to it with the [checklist](#upgrade-an-older-app).

## Overview

One MCP endpoint (`MCP_KIT_WEB_PATH`, route name `mcp-kit.tasks`) accepts two kinds of sign-in:

| Sign-in | Used by | How |
|---|---|---|
| OAuth 2.1 (Laravel Passport) | Claude.ai, Claude Desktop, ChatGPT, Grok, Gemini CLI | The app opens our login and consent page. Nothing to copy |
| Sanctum token | Claude Code, scripts | Settings → MCP Tokens → Generate Token, sent as a header |

Keep **one server per product**. Put role differences in each tool's permission check, not in a second
endpoint.

## How Sign-in Works

```mermaid
sequenceDiagram
    participant AI as AI app
    participant App as This application
    participant User
    AI->>App: POST /mcp without a token
    App-->>AI: 401 + WWW-Authenticate (resource_metadata)
    AI->>App: GET /.well-known/oauth-protected-resource/...
    AI->>App: GET /.well-known/oauth-authorization-server
    AI->>App: POST /oauth/register (its redirect address)
    AI->>User: Opens /oauth/authorize
    User->>App: Logs in, selects Authorize
    App-->>AI: Redirect with a code
    AI->>App: POST /oauth/token (code + PKCE verifier)
    AI->>App: POST /mcp with the access token
```

## What Each Part Does

| Part | Where | Why it matters |
|---|---|---|
| Packages | `laravel/passport` ^13.13, `laravel-mcp-kit` ^1.3 (`laravel/mcp` 1.x) | Older `laravel/mcp` leaves `token_endpoint_auth_methods_supported` out of the metadata |
| Switch | `MCP_KIT_WEB_OAUTH_ENABLED=true` | Off means tokens only, and no OAuth tables |
| Redirect rules | `config/mcp.php` | Any `https://`, plain `http` only to the user's own machine. ChatGPT's address changes per connection, so a fixed list fails |
| Local apps | `App\Mcp\LocalhostAuthCodeGrant` | Claude Code and Gemini CLI use a new `localhost` port for each sign-in. Passport allows that only for `127.0.0.1` |
| Passport keys | Migration `9999_12_31_000020_create_passport_keys` | Without keys everything works until the last step, then 500 |
| Guard order | `auth:sanctum,api` | Sanctum first: Passport drops the header when the token is not its own |
| Permissions guard | `User::$guard_name = 'web'` | Over OAuth the guard is `api`, where the user would hold no permissions |
| Kit abilities | `AdminServiceProvider::defineMcpKitGates()` | All 12 must be mapped. An unmapped ability denies everyone |
| Consent page | `resources/views/vendor/mcp-kit/authorize.blade.php` | Names the app and where it returns. Buttons lock after the first click |
| CSP | `SecurityHeaders::oauthRedirectOrigin()` | `form-action 'self'` blocks the redirect back to the AI app. The consent page alone also allows that app's origin |
| Always ask | `AlwaysAskOAuthConsent` | Passport would skip consent for a known app, and the login page's CSP would block the redirect |
| Registration limit | `AppServiceProvider::guardMcpRoutes()` | Anyone may register an app: 30 per minute per IP |
| Suspended users | `EnsureUserIsNotSuspended` on the MCP route | Session checks do not cover token requests |
| Audit trail | `config/audit.php` guards `web`, `sanctum`, `api` | Otherwise changes made over MCP have no user |
| Disconnect | Settings → MCP Tokens → Connected Apps | Revokes access tokens, refresh tokens and unused codes |

## Redirect Addresses

| App | Address it registers |
|---|---|
| Claude.ai, Claude Desktop | `https://claude.ai/api/mcp/auth_callback` |
| ChatGPT | `https://chatgpt.com/connector_platform_oauth_redirect` or `https://chatgpt.com/connector/oauth/{callback_id}` |
| Claude Code, Gemini CLI | `http://localhost:<any port>/...` |
| Grok | Not published |

An app with stricter needs can list exact hosts instead of `https://`. Every new AI app then needs a
release, so choose that on purpose.

## Logo, Name and Description

No AI app fills in everything by itself. What we control:

| Where | What it shows | What we do |
|---|---|---|
| ChatGPT, own connector | What the person types and uploads in its form | Settings → MCP Tokens has the name, description and logo ready to copy |
| Claude.ai, own connector | The name from the add dialog, and by users' reports the favicon Google holds for the **root domain** | "Add to Claude" fills in name and address. Put a favicon on the root domain (`example.com`), not only on `app.example.com` |
| Claude Desktop, own connector | Reported to show a letter, not a logo | Nothing yet |
| Any app that reads `serverInfo` | Title, description, website, icons | Sent on every connection |

The kit sends `serverInfo` for its own `TaskServer` only. **An app with its own MCP server must add
`use ShowsAppIdentity;`** (`App\Concerns`), or it sends just a name and version. Then:

- Replace `public/app-icon-512.png`, `apple-touch-icon.png` and `favicon.svg` with the product's logo
- Set `MCP_KIT_SERVER_DESCRIPTION` to one plain sentence

An app that was connected before the change keeps what it saved: remove it and add it again.

Sources: [Claude install links](https://claude.com/docs/connectors/building/directory-vs-custom),
[reports on Claude's icons](https://github.com/anthropics/claude-ai-mcp/issues/152).

## Apps with Workspaces, Companies or Outlets

A Passport token knows only the user. If data belongs to a tenant, the token must be tied to one:

1. The consent page asks which tenant, listing only those the person belongs to.
2. Replace Passport's approve route with your own controller. It checks membership again and stores user,
   OAuth client and tenant in one record.
3. A listener on Passport's `AccessTokenCreated` ties every new token to that record, refreshed ones too.
4. The MCP middleware reads the tenant from the record, and refuses a token that has none.
5. Test that a token for one tenant cannot read another.

Where each tenant has its own database, also decide where the OAuth tables live and what the issuer is
before writing code.

## Server and DNS

| Check | Requirement |
|---|---|
| Address | Public HTTPS on port 443 with a valid certificate. AI apps cannot reach a VPN or private network |
| DNS | A plain record or a proxied one (Cloudflare) both work |
| `APP_URL` | The public `https://` address. It is the OAuth issuer |
| `TRUSTED_PROXIES` | Set when behind a proxy, or the metadata may say `http://` |
| nginx | `/.well-known/*` and `/oauth/*` must reach Laravel. Many panels block paths that start with a dot |
| Cloudflare | "Block AI bots" off, or an exception for the MCP path, `/oauth/*` and `/.well-known/*` |
| Passport keys | Kept between releases. If a deploy replaces `storage/`, set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` |

nginx, before the rule that blocks dotfiles:

```nginx
location ^~ /.well-known/ {
    try_files $uri /index.php?$query_string;
}
```

Let Laravel answer discovery. Do not paste the JSON into the nginx config: one stray line break makes it
invalid, and a lenient app will still connect, so nobody notices.

## Check a Live Site

```bash
SITE=https://app.example.com
MCP=mcp/tasks

# Both must print valid JSON with https:// addresses
curl -s $SITE/.well-known/oauth-authorization-server | jq .
curl -s $SITE/.well-known/oauth-protected-resource/$MCP | jq .

# 401, and a WWW-Authenticate header with resource_metadata
curl -s -o /dev/null -D - -X POST $SITE/$MCP -H 'Accept: application/json' | grep -iE '^HTTP|www-authenticate'
```

Then connect for real from **Claude.ai and ChatGPT**, and run one tool in each. Claude alone is not
enough: it accepts setups that ChatGPT refuses.

## Troubleshooting

| What you see | Cause | Fix |
|---|---|---|
| ChatGPT: "Some app settings were rejected" | Registration refused its redirect address, or the metadata is incomplete | Redirect rules in `config/mcp.php`; `laravel/mcp` 1.x |
| 403 "auth token ... is different from the session auth token" | The CSP blocked the redirect, then a second click reused the spent token | The consent page CSP rule and the button lock |
| Authorize does nothing | Same CSP block. The browser console shows `form-action` | Same |
| Consent works, then the connection fails | Passport keys are missing | Run `php artisan migrate`, or set the keys in env |
| Connected, but every tool is denied | Permissions looked up on the `api` guard, or abilities not mapped | `$guard_name = 'web'`; `defineMcpKitGates()` |
| "Couldn't reach the MCP server" | `/.well-known/*` gives 403 or a web page | nginx dotfile rule; Cloudflare AI bot blocking |
| Metadata shows `http://` | Proxy not trusted | `APP_URL`, `TRUSTED_PROXIES` |

## Upgrade an Older App

- [ ] `composer require laravel/passport:^13.13 cleaniquecoders/laravel-mcp-kit:^1.3 -W`, then `composer audit`
- [ ] Copy `config/mcp.php`, the keys migration, `AlwaysAskOAuthConsent`, `RevokeOAuthAccess`, `LocalhostAuthCodeGrant`
      (with its `extend()` in `AppServiceProvider::register()`), the consent page
- [ ] Merge `SecurityHeaders`, `EnsureUserIsNotSuspended`, `AppServiceProvider::guardMcpRoutes()`,
      `AdminServiceProvider::defineMcpKitGates()`, `User::$guard_name`, `config/audit.php`, the MCP Tokens page
      and the `InvalidAuthTokenException` mapping in `bootstrap/app.php`
- [ ] Copy `tests/Feature/Mcp/McpOAuthTest.php` and make it pass
- [ ] If the app has its own `routes/ai.php`, keep the route name `mcp-kit.tasks`, or change `guardMcpRoutes()`
- [ ] Data belongs to a tenant: add the tenant picker above
- [ ] Set `MCP_KIT_WEB_OAUTH_ENABLED=true` on the server, then run migrations
- [ ] Run the live checks, then connect from Claude.ai and ChatGPT

## Cross-References

- [Access Control](06-access-control.md)
- [Deployment Process](../04-deployment/01-deployment.md)
- [RFC 9728](https://www.rfc-editor.org/rfc/rfc9728), [RFC 8414](https://www.rfc-editor.org/rfc/rfc8414),
  [RFC 7591](https://www.rfc-editor.org/rfc/rfc7591)
