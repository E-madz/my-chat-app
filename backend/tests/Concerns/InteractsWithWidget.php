<?php

namespace Tests\Concerns;

use App\Models\Site;
use App\Models\Visitor;

trait InteractsWithWidget
{
    /** The origin SiteFactory allows by default. */
    protected string $widgetOrigin = 'https://widget.test';

    /**
     * Headers a browser on the customer's site would send.
     *
     * @return array<string, string>
     */
    protected function widgetHeaders(?string $token = null, ?string $origin = null): array
    {
        return array_filter([
            'Origin' => $origin ?? $this->widgetOrigin,
            'Authorization' => $token ? "Bearer {$token}" : null,
        ]);
    }

    /** @return array{0: Visitor, 1: array<string, string>} */
    protected function visitorWithHeaders(?Site $site = null): array
    {
        [$visitor, $token] = Visitor::issueFor($site ?? Site::factory()->create());

        return [$visitor, $this->widgetHeaders($token)];
    }
}
