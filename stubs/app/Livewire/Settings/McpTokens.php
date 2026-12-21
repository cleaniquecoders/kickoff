<?php

namespace App\Livewire\Settings;

use App\Actions\Mcp\RevokeOAuthAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Laravel\Passport\Token;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Self-service MCP token management (settings sidebar page).
 *
 * Two ways in: Sanctum personal access tokens for clients that send a header
 * (Claude Code), and OAuth (Passport) for apps that sign in through the browser
 * (Claude.ai, ChatGPT, Grok, Gemini), listed under "Connected Apps".
 *
 * Adapted from the laravel-mcp-kit `mcp-kit-ui` stub to live inside the
 * shared settings layout and match the app's card/table styling.
 */
#[Layout('components.layouts.app')]
#[Title('MCP Tokens')]
class McpTokens extends Component
{
    public string $tokenName = '';

    /** The plaintext token, shown exactly once right after creation. */
    public ?string $plainTextToken = null;

    public function mount(): void
    {
        abort_unless(config('mcp-kit.enabled', true), 404);

        abort_unless(
            auth()->user()?->canAny([
                config('mcp-kit.abilities.view-tasks', 'mcp-kit.view-tasks'),
                config('mcp-kit.abilities.manage-tasks', 'mcp-kit.manage-tasks'),
            ]),
            403,
        );
    }

    /** @return Collection<int, PersonalAccessToken> */
    #[Computed]
    public function tokens(): Collection
    {
        return auth()->user()->tokens()->latest()->get();
    }

    /**
     * What an AI app asks for when someone adds this server. Claude takes name and address from a link;
     * ChatGPT has a form, so the person copies them.
     *
     * @return array{name: string, description: string, address: string, logo: string, claude: string}
     */
    public function connector(): array
    {
        $name = (string) (config('mcp-kit.server.title') ?: config('app.name'));
        $address = route('mcp-kit.tasks');

        return [
            'name' => $name,
            'description' => (string) config('mcp-kit.server.description'),
            'address' => $address,
            'logo' => asset('app-icon-512.png'),
            'claude' => 'https://claude.ai/customize/connectors?'.http_build_query([
                'modal' => 'add-custom-connector',
                'connectorName' => $name,
                'connectorUrl' => $address,
            ], encoding_type: PHP_QUERY_RFC3986),
        ];
    }

    public function oauthEnabled(): bool
    {
        return (bool) config('mcp-kit.web.oauth.enabled', false);
    }

    /**
     * One row per app this user has let in: its newest token that is live or can still be refreshed.
     *
     * @return Collection<int, Token>
     */
    #[Computed]
    public function connectedApps(): Collection
    {
        if (! $this->oauthEnabled()) {
            return collect();
        }

        return Token::query()
            ->with('client')
            ->where('user_id', auth()->id())
            ->where('revoked', false)
            ->where(fn ($query) => $query
                ->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn ($refresh) => $refresh->where('revoked', false)->where('expires_at', '>', now())))
            ->latest()
            ->get()
            ->unique('client_id')
            ->values();
    }

    public function disconnect(string $clientId, RevokeOAuthAccess $revoke): void
    {
        $revoke->handle(auth()->user(), $clientId);
        unset($this->connectedApps);

        $this->dispatch('toast', type: 'success', message: __('App disconnected.'));
    }

    public function createToken(): void
    {
        $this->validate(['tokenName' => ['required', 'string', 'max:255']]);

        $this->plainTextToken = auth()->user()
            ->createToken($this->tokenName)
            ->plainTextToken;

        $this->reset('tokenName');
        unset($this->tokens);

        $this->dispatch('toast', type: 'success', message: __('Token generated. Copy it now — it will not be shown again.'));
    }

    public function revoke(string $id): void
    {
        auth()->user()->tokens()->whereKey($id)->delete();
        unset($this->tokens);

        $this->dispatch('toast', type: 'success', message: __('Token revoked.'));
    }

    public function render(): View
    {
        return view('livewire.settings.mcp-tokens');
    }
}
