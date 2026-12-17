<?php

namespace Modules\Events\Support;

use App\Models\User;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Collection;
use Modules\Events\Contracts\EventInfoProvider;
use Modules\Events\Contracts\EventUsageProvider;
use Modules\Events\Models\Event;

/**
 * Extension point of the event: other modules add tabs to the page of an event, badges and facts
 * (EventInfoProvider) and reasons against deleting (EventUsageProvider). Like ItemExtensions in
 * the core, providers are class names, resolved per call (no state between requests).
 */
class EventExtensions
{
    /**
     * @var list<array{key: string, title: string, component: string, permission: string|null, module: string|null, order: int, icon: string}>
     */
    private array $tabs = [];

    /**
     * @var list<array{class: class-string<EventInfoProvider>, module: string|null}>
     */
    private array $infos = [];

    /**
     * @var list<array{class: class-string<EventUsageProvider>, module: string|null}>
     */
    private array $usages = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * Add a tab to the page of an event. The component gets the prop "event" (id, name, times)
     * and loads its own data.
     *
     * @param  string  $key  part of the address, /events/{event}/{key}
     * @param  string  $component  "<Module>::<Component>" in resources/js/components of the module
     */
    public function addTab(string $key, string $title, string $component, string $icon, ?string $permission = null, ?string $module = null, int $order = 100): void
    {
        $this->tabs[] = compact('key', 'title', 'component', 'permission', 'module', 'order', 'icon');
    }

    /**
     * @param  class-string<EventInfoProvider>  $class
     */
    public function addInfo(string $class, ?string $module = null): void
    {
        $this->infos[] = compact('class', 'module');
    }

    /**
     * @param  class-string<EventUsageProvider>  $class
     */
    public function addUsage(string $class, ?string $module = null): void
    {
        $this->usages[] = compact('class', 'module');
    }

    /**
     * Tabs the user may see, in their order.
     *
     * @return list<array{key: string, title: string, component: string, icon: string, module: string|null}>
     */
    public function tabsFor(User $user): array
    {
        $tabs = array_filter($this->tabs, fn (array $tab) => $this->isOn($tab['module']) && ($tab['permission'] === null || $user->can($tab['permission'])));
        usort($tabs, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return array_values(array_map(fn (array $tab) => array_intersect_key($tab, array_flip(['key', 'title', 'component', 'icon', 'module'])), $tabs));
    }

    /**
     * Badges of all providers by event id.
     *
     * @param  Collection<int, Event>  $events
     * @return array<int, list<array{text: string, variant: string}>>
     */
    public function badges(Collection $events, User $user): array
    {
        $badges = [];
        foreach ($this->providers($this->infos) as $provider) {
            foreach ($provider->badges($events, $user) as $id => $list) {
                $badges[$id] = [...($badges[$id] ?? []), ...$list];
            }
        }

        return $badges;
    }

    /**
     * Facts of all providers for one event.
     *
     * @return list<array{label: string, text: string, href: string|null}>
     */
    public function facts(Event $event, User $user): array
    {
        $facts = [];
        foreach ($this->providers($this->infos) as $provider) {
            $facts = [...$facts, ...$provider->facts($event, $user)];
        }

        return $facts;
    }

    /**
     * The first reason against deleting the event, or null. Asks modules that are off too: their
     * data is still there.
     */
    public function blocksDeletion(Event $event): ?string
    {
        foreach ($this->usages as $usage) {
            if ($reason = app($usage['class'])->blocksDeletion($event)) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * @template T
     *
     * @param  list<array{class: class-string<T>, module: string|null}>  $list
     * @return list<T>
     */
    private function providers(array $list): array
    {
        return array_values(array_map(fn (array $entry) => app($entry['class']), array_filter($list, fn (array $entry) => $this->isOn($entry['module']))));
    }

    private function isOn(?string $module): bool
    {
        return $module === null || $this->modules->isActive($module);
    }
}
