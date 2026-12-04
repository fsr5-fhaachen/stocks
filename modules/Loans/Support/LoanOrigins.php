<?php

namespace Modules\Loans\Support;

use App\Support\Modules\ModuleRegistry;
use Closure;
use Modules\Loans\Models\Loan;

/**
 * Extension point for other modules: where a loan came from, shown on its page with a link (e.g.
 * "Aus Anfrage A-2026-0001" of the public page). The loan module itself knows no other module.
 */
class LoanOrigins
{
    /**
     * @var list<array{resolver: Closure(Loan): (array{label: string, text: string, href: string}|null), module: string}>
     */
    private array $resolvers = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * Register a resolver that returns label, text and address of the origin, or null.
     *
     * @param  Closure(Loan): (array{label: string, text: string, href: string}|null)  $resolver
     */
    public function add(Closure $resolver, string $module): void
    {
        $this->resolvers[] = ['resolver' => $resolver, 'module' => $module];
    }

    /**
     * Origins of a loan from the active modules.
     *
     * @return list<array{label: string, text: string, href: string}>
     */
    public function of(Loan $loan): array
    {
        return array_values(array_filter(array_map(
            fn (array $entry) => $this->modules->isActive($entry['module']) ? ($entry['resolver'])($loan) : null,
            $this->resolvers,
        )));
    }
}
