<?php

namespace App\Support\Extensions;

use App\Support\Modules\ModuleRegistry;

/**
 * Extension point for the start page of guests on "/" (documentation/MODULES.md). A module can
 * set an invokable controller that shows its own start page, e.g. the public page of the module
 * "catalog". Without one, or while its module is off, guests land on the login as before; logged
 * in members always go to the dashboard (App\Http\Controllers\HomeController).
 */
class GuestHome
{
    /**
     * @var array{controller: class-string, module: string}|null
     */
    private ?array $home = null;

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * Set the controller of the start page.
     *
     * @param  class-string  $controller  invokable controller
     * @param  string  $module  key of the module, ignored while the module is off
     */
    public function set(string $controller, string $module): void
    {
        $this->home = compact('controller', 'module');
    }

    /**
     * Controller of the start page, null while there is none or its module is off.
     *
     * @return class-string|null
     */
    public function controller(): ?string
    {
        return $this->home !== null && $this->modules->isActive($this->home['module']) ? $this->home['controller'] : null;
    }
}
