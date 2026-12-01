<?php

namespace App\Support\Products;

use App\Support\Settings;

/**
 * User agent of requests to product databases. Open Food Facts asks every app to name itself, so
 * the operators can reach the instance if something goes wrong: only it gets the address and the
 * contact of the instance (string form). Every other host (UPCitemdb, the shops behind its images)
 * gets the generic form without them.
 */
class UserAgent
{
    /**
     * Name without anything that points to the instance.
     */
    public const GENERIC = 'Stocks/1.0';

    public function __construct(private readonly Settings $settings) {}

    /**
     * User agent for hosts that do not ask for a contact.
     */
    public function generic(): string
    {
        return self::GENERIC;
    }

    public function __toString(): string
    {
        $contact = array_filter([config('app.url'), $this->settings->get('legal.contact_email')]);

        return 'Stocks/'.config('stocks.version').($contact ? ' ('.implode('; ', $contact).')' : '');
    }
}
