<?php

namespace Modules\Catalog\Enums;

/**
 * The two loan portals of the public page: open for everybody, and for the councils
 * ("Fachschaftsräte") behind one shared password. The council portal shows the public items too.
 */
enum Portal: string
{
    case Public = 'public';
    case Councils = 'councils';

    /**
     * German name, e.g. on the start page and in the list of requests.
     */
    public function label(): string
    {
        return match ($this) {
            self::Public => 'Öffentlicher Verleih',
            self::Councils => 'Verleih für Fachschaftsräte',
        };
    }

    /**
     * Part of the address: /verleih and /verleih/fsr.
     */
    public function path(): string
    {
        return match ($this) {
            self::Public => '/verleih',
            self::Councils => '/verleih/fsr',
        };
    }

    /**
     * Columns of the items released for the portal: the council portal shows the public ones too.
     *
     * @return list<string>
     */
    public function releaseColumns(): array
    {
        return match ($this) {
            self::Public => ['catalog_public'],
            self::Councils => ['catalog_public', 'catalog_councils'],
        };
    }

    /**
     * Key of the setting that switches the portal on.
     */
    public function settingKey(): string
    {
        return "catalog.{$this->value}_enabled";
    }
}
