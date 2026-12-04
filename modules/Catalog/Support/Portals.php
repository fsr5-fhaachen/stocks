<?php

namespace Modules\Catalog\Support;

use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Modules\Catalog\Enums\Portal;

/**
 * State of the two portals: switched on, and for the council portal whether this browser entered
 * the password. A password unlock holds for the browser session and at most UNLOCK_HOURS; it is
 * bound to the stored password hash, so a new password locks every browser again.
 */
class Portals
{
    /**
     * Hours an unlock of the council portal holds at most.
     *
     * @var int
     */
    public const UNLOCK_HOURS = 24;

    public function __construct(private readonly Settings $settings) {}

    /**
     * Check if the portal is switched on. The council portal needs a password as well.
     */
    public function isOpen(Portal $portal): bool
    {
        return (bool) $this->settings->get($portal->settingKey())
            && ($portal !== Portal::Councils || $this->hasPassword());
    }

    /**
     * Check if a password for the council portal is set.
     */
    public function hasPassword(): bool
    {
        return filled($this->settings->get('catalog.councils_password'));
    }

    /**
     * Check a password for the council portal.
     */
    public function checkPassword(string $password): bool
    {
        return $this->hasPassword() && Hash::check($password, (string) $this->settings->get('catalog.councils_password'));
    }

    /**
     * Remember in the session that the council portal was unlocked.
     */
    public function unlock(Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put('catalog.unlocked_at', now()->getTimestamp());
        $request->session()->put('catalog.unlocked_version', $this->version());
    }

    /**
     * Check if this session unlocked the council portal with the current password, not longer
     * than UNLOCK_HOURS ago. Logged in members need no password (they come from the dashboard).
     */
    public function isUnlocked(Request $request): bool
    {
        if ($request->user() !== null) {
            return true;
        }
        $at = $request->session()->get('catalog.unlocked_at');

        return is_int($at)
            && $at > now()->subHours(self::UNLOCK_HOURS)->getTimestamp()
            && hash_equals($this->version(), (string) $request->session()->get('catalog.unlocked_version'));
    }

    /**
     * Check if the session may see the portal (open, and unlocked for the councils).
     */
    public function allows(Request $request, Portal $portal): bool
    {
        return $this->isOpen($portal) && ($portal !== Portal::Councils || $this->isUnlocked($request));
    }

    /**
     * Short fingerprint of the stored password hash; never the hash itself in the session.
     */
    private function version(): string
    {
        return substr(hash('sha256', (string) $this->settings->get('catalog.councils_password')), 0, 16);
    }
}
