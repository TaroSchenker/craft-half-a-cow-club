<?php

declare(strict_types=1);

namespace halfacowclub\crafthalfacowclub\variables;

use craft\helpers\Template;
use halfacowclub\crafthalfacowclub\Plugin;
use halfacowclub\crafthalfacowclub\services\BeefCalculatorService;
use Twig\Markup;

/**
 * Twig variable bound to `craft.halfACowClub`.
 */
class HalfACowClubVariable
{
    private BeefCalculatorService $service;

    public function __construct(?BeefCalculatorService $service = null)
    {
        $this->service = $service ?? (Plugin::$plugin !== null ? Plugin::$plugin->getCalculator() : new BeefCalculatorService());
    }

    /**
     * Calculate yield, cost, cut breakdown, servings, and freezer sizing for a share.
     *
     * Usage in Twig:
     *   {% set est = craft.halfACowClub.yield('half', { pricePerLbHanging: 6.20 }) %}
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function yield(string $shareSize = 'half', array $options = []): array
    {
        return $this->service->yield($shareSize, $options);
    }

    /**
     * Calculate chest & upright freezer capacity needed for packaged beef pounds.
     *
     * Usage in Twig:
     *   {% set freezer = craft.halfACowClub.freezerSpace(219) %}
     *
     * @return array<string, mixed>
     */
    public function freezerSpace(float|int $packagedLbs): array
    {
        return $this->service->freezerSpace((float) $packagedLbs);
    }

    /**
     * Compare 1/8, 1/4, 1/2, and Whole Cow shares side-by-side.
     *
     * Usage in Twig:
     *   {% set shares = craft.halfACowClub.compareShares({ pricePerLbHanging: 6.20 }) %}
     *
     * @param array<string, mixed> $options
     * @return array<int, array<string, mixed>>
     */
    public function compareShares(array $options = []): array
    {
        return $this->service->compareShares($options);
    }

    /**
     * Return all 8 USDA beef primal cuts and sub-cuts.
     *
     * Usage in Twig:
     *   {% for primal in craft.halfACowClub.primalCuts() %}
     *
     * @return array<int, array<string, mixed>>
     */
    public function primalCuts(): array
    {
        return $this->service->primalCuts();
    }

    /**
     * Render a self-contained responsive Bulk Beef Share & Freezer Calculator widget.
     *
     * Usage in Twig:
     *   {{ craft.halfACowClub.widget({ defaultShare: 'half', theme: 'light' }) }}
     *
     * @param array<string, mixed> $options
     */
    public function widget(array $options = []): Markup
    {
        $html = $this->service->renderWidgetHtml($options);
        if (class_exists(Template::class)) {
            return Template::raw($html);
        }

        return new Markup($html, 'UTF-8');
    }
}
