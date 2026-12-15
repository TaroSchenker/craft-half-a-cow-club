<?php

declare(strict_types=1);

namespace halfacowclub\crafthalfacowclub\twig;

use craft\helpers\Template;
use halfacowclub\crafthalfacowclub\services\BeefCalculatorService;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFunction;

/**
 * Registers convenience Twig function `{{ halfACowClubWidget(options) }}`.
 */
class HalfACowClubTwigExtension extends AbstractExtension
{
    private BeefCalculatorService $service;

    public function __construct(?BeefCalculatorService $service = null)
    {
        $this->service = $service ?? new BeefCalculatorService();
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('halfACowClubWidget', [$this, 'renderWidget']),
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    public function renderWidget(array $options = []): Markup
    {
        $html = $this->service->renderWidgetHtml($options);
        if (class_exists(Template::class)) {
            return Template::raw($html);
        }

        return new Markup($html, 'UTF-8');
    }
}
