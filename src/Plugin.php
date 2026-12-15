<?php

declare(strict_types=1);

namespace halfacowclub\crafthalfacowclub;

use Craft;
use craft\base\Plugin as BasePlugin;
use craft\web\twig\variables\CraftVariable;
use halfacowclub\crafthalfacowclub\services\BeefCalculatorService;
use halfacowclub\crafthalfacowclub\twig\HalfACowClubTwigExtension;
use halfacowclub\crafthalfacowclub\variables\HalfACowClubVariable;
use yii\base\Event;

/**
 * Half a Cow Club Bulk Beef Share & Freezer Calculator plugin for Craft CMS 4 & 5.
 *
 * Exposes `craft.halfACowClub` (`yield`, `freezerSpace`, `compareShares`,
 * `primalCuts`, `widget`) and `{{ halfACowClubWidget() }}` with zero external calls.
 */
class Plugin extends BasePlugin
{
    public static ?Plugin $plugin = null;

    public string $schemaVersion = '1.0.0';

    private ?BeefCalculatorService $calculatorService = null;

    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function (Event $event): void {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('halfACowClub', HalfACowClubVariable::class);
            }
        );

        if (Craft::$app->view !== null) {
            Craft::$app->view->registerTwigExtension(new HalfACowClubTwigExtension($this->getCalculator()));
        }
    }

    public function getCalculator(): BeefCalculatorService
    {
        if ($this->calculatorService === null) {
            $this->calculatorService = new BeefCalculatorService();
        }

        return $this->calculatorService;
    }
}
