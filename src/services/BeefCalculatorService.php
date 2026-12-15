<?php

declare(strict_types=1);

namespace halfacowclub\crafthalfacowclub\services;

/**
 * Pure offline Bulk Beef Share, Yield, Price, Primal Cut, and Freezer Space calculator service.
 * Mirrors Half a Cow Club's calculator.ts, beef-tools.ts, and beef-cuts-data.ts with zero external dependencies.
 */
class BeefCalculatorService
{
    public const POUNDS_PER_CUBIC_FOOT = 35.0;
    public const FREEZER_BUFFER = 1.2;
    public const TAKE_HOME_RATIO = 0.625;
    public const AVG_WHOLE_COW_HANGING_WEIGHT = 700.0;
    public const SERVING_SIZE_OZ = 6.0;
    public const OZ_PER_POUND = 16.0;

    public const DISCLAIMER = 'Indicative planning estimates (62.5% packaged take-home yield from hanging weight; 35 lbs packaged beef per cubic foot plus a 20% freezer organization buffer), not a farm or butcher quote.';

    /** @var array<string, float> */
    public const SHARE_MULTIPLIERS = [
        'eighth'  => 0.125,
        'quarter' => 0.25,
        'half'    => 0.5,
        'whole'   => 1.0,
    ];

    /** @var array<string, array{min: int, max: int, label: string}> */
    public const SHARE_WEIGHTS = [
        'eighth'  => ['min' => 50, 'max' => 60, 'label' => '1/8 Cow'],
        'quarter' => ['min' => 100, 'max' => 130, 'label' => '1/4 Cow'],
        'half'    => ['min' => 200, 'max' => 250, 'label' => '1/2 Cow'],
        'whole'   => ['min' => 400, 'max' => 500, 'label' => 'Whole Cow'],
    ];

    /** @var array<string, array{percent: float, label: string, description: string, groceryPrice: float}> */
    public const CUT_BREAKDOWN = [
        'groundBeef' => [
            'percent'      => 0.40,
            'label'        => 'Ground Beef',
            'description'  => 'Versatile for burgers, tacos, meatballs',
            'groceryPrice' => 6.50,
        ],
        'steaks' => [
            'percent'      => 0.20,
            'label'        => 'Steaks',
            'description'  => 'Ribeye, NY strip, sirloin, filet mignon',
            'groceryPrice' => 18.00,
        ],
        'roasts' => [
            'percent'      => 0.20,
            'label'        => 'Roasts',
            'description'  => 'Chuck, rump, brisket, arm roast',
            'groceryPrice' => 9.00,
        ],
        'otherCuts' => [
            'percent'      => 0.12,
            'label'        => 'Other Cuts',
            'description'  => 'Short ribs, stew meat, kabob meat',
            'groceryPrice' => 8.00,
        ],
        'bonesAndOrgans' => [
            'percent'      => 0.08,
            'label'        => 'Bones & Organs',
            'description'  => 'Soup bones, liver, heart (if requested)',
            'groceryPrice' => 3.00,
        ],
    ];

    /** @var array{min: int, max: int} */
    public const STEAKS_PER_HALF = ['min' => 30, 'max' => 40];

    /** @var array{min: int, max: int} */
    public const ROASTS_PER_HALF = ['min' => 10, 'max' => 14];

    /** @var array<int, array{size: int, type: string, price: string, fits: string}> */
    public const FREEZER_OPTIONS = [
        ['size' => 5,  'type' => 'Small chest freezer',       'price' => '$150-250', 'fits' => 'eighth or quarter cow'],
        ['size' => 7,  'type' => 'Compact chest freezer',     'price' => '$200-300', 'fits' => 'quarter cow with room'],
        ['size' => 10, 'type' => 'Medium chest freezer',      'price' => '$250-400', 'fits' => 'half cow'],
        ['size' => 14, 'type' => 'Large chest freezer',       'price' => '$350-500', 'fits' => 'half cow with room'],
        ['size' => 18, 'type' => 'Extra large chest freezer', 'price' => '$450-600', 'fits' => 'whole cow'],
        ['size' => 22, 'type' => 'Full-size chest freezer',   'price' => '$500-700', 'fits' => 'whole cow with room'],
    ];

    private static bool $assetsEmitted = false;
    private static int $instanceCounter = 0;

    public static function resetAssetState(): void
    {
        self::$assetsEmitted = false;
        self::$instanceCounter = 0;
    }

    public static function roundCents(float $value): float
    {
        if (!is_finite($value) || $value == 0.0) {
            return 0.0;
        }
        $sign = $value < 0.0 ? -1.0 : 1.0;
        $parts = explode('e', sprintf('%.14e', abs($value)));
        $shifted = (float) ($parts[0] . 'e' . ((int) ($parts[1] ?? 0) + 2));

        return ($sign * floor($shifted + 0.5)) / 100.0;
    }

    public static function roundHalfUp(float $value): int
    {
        return (int) floor($value + 0.5);
    }

    public static function normalizeShareSize(string $shareSize): string
    {
        $clean = strtolower(trim($shareSize));
        return isset(self::SHARE_MULTIPLIERS[$clean]) ? $clean : 'half';
    }

    public static function defaultKillFeeForShare(string $shareSize, float $baseHalfOrWholeFee = 85.0): float
    {
        $share = self::normalizeShareSize($shareSize);
        $base = max(0.0, $baseHalfOrWholeFee);
        if ($share === 'eighth') {
            return self::roundCents($base / 8.0);
        }
        if ($share === 'quarter') {
            return self::roundCents($base / 4.0);
        }

        return self::roundCents($base);
    }

    public static function groceryMixPricePerLb(): float
    {
        $sum = 0.0;
        foreach (self::CUT_BREAKDOWN as $cut) {
            $sum += $cut['percent'] * $cut['groceryPrice'];
        }
        return $sum;
    }

    /**
     * Calculate chest & upright freezer capacity for packaged beef weight in lbs.
     *
     * @return array<string, mixed>
     */
    public function freezerSpace(float $packagedLbs): array
    {
        $lbs = max(0.0, $packagedLbs);
        $cubicFeetNeeded = $lbs / self::POUNDS_PER_CUBIC_FOOT;
        $exactBuffered = $cubicFeetNeeded * self::FREEZER_BUFFER;
        $recommendedMin = (int) ceil($exactBuffered);

        $matched = self::FREEZER_OPTIONS[count(self::FREEZER_OPTIONS) - 1];
        foreach (self::FREEZER_OPTIONS as $option) {
            if ($option['size'] >= $recommendedMin) {
                $matched = $option;
                break;
            }
        }

        $chestSize = max($recommendedMin, $matched['size']);
        $freezerType = $recommendedMin > $matched['size'] ? 'Total freezer capacity' : $matched['type'];
        $priceRange = $recommendedMin > $matched['size'] ? 'Varies' : $matched['price'];

        $minUpright = max(
            $chestSize + 1,
            (int) ceil($exactBuffered / 0.85),
            (int) ceil($exactBuffered) + 1
        );
        $maxUpright = $minUpright + 2;
        $uprightRecommendation = $minUpright > 21
            ? sprintf('%d-%d cu ft total upright capacity (typically two upright freezers)', $minUpright, $maxUpright)
            : sprintf('%d-%d cu ft upright freezer', $minUpright, $maxUpright);

        return [
            'packagedLbs'           => self::roundHalfUp($lbs),
            'cubicFeetNeeded'       => self::roundHalfUp($cubicFeetNeeded * 10.0) / 10.0,
            'bufferedCubicFeet'     => self::roundHalfUp($exactBuffered * 10.0) / 10.0,
            'recommendedSize'       => $chestSize,
            'freezerType'           => $freezerType,
            'priceRange'            => $priceRange,
            'fits'                  => $matched['fits'],
            'uprightMinSize'        => $minUpright,
            'uprightMaxSize'        => $maxUpright,
            'uprightRecommendation' => $uprightRecommendation,
        ];
    }

    /**
     * Calculate servings and household duration.
     *
     * @return array<string, mixed>
     */
    public function servings(float $takeHomePounds, int $mealsPerWeek = 4, float $servingSizeOz = self::SERVING_SIZE_OZ): array
    {
        $meals = max(1, $mealsPerWeek);
        $oz = max(1.0, $servingSizeOz);
        $totalServings = (int) floor(($takeHomePounds * self::OZ_PER_POUND) / $oz);
        $weeksOfMeals = (int) floor($totalServings / $meals);
        $monthsOfMeals = self::roundHalfUp(($weeksOfMeals / 4.33) * 10.0) / 10.0;

        if ($monthsOfMeals >= 12.0) {
            $recommendation = '1-2 people for a year, or 4+ people for 6 months';
        } elseif ($monthsOfMeals >= 6.0) {
            $recommendation = '2-3 people for 6+ months, or 4-5 people for 3-4 months';
        } elseif ($monthsOfMeals >= 3.0) {
            $recommendation = '3-4 people for 3+ months, or larger family for shorter time';
        } else {
            $recommendation = 'Good starter amount for any family size';
        }

        return [
            'totalServings'            => $totalServings,
            'totalPounds'              => self::roundHalfUp($takeHomePounds),
            'mealsPerWeek'             => $meals,
            'weeksOfMeals'             => $weeksOfMeals,
            'monthsOfMeals'            => $monthsOfMeals,
            'servingsPerPerson'        => self::roundHalfUp($totalServings / 4.0),
            'familySizeRecommendation' => $recommendation,
        ];
    }

    /**
     * Calculate yield, cut weights, price breakdown, servings, and freezer capacity for a share.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function yield(string $shareSize = 'half', array $options = []): array
    {
        $share = self::normalizeShareSize($shareSize);
        $customHanging = isset($options['hangingWeightLbs']) && is_numeric($options['hangingWeightLbs']) && (float) $options['hangingWeightLbs'] > 0.0
            ? (float) $options['hangingWeightLbs']
            : null;

        $hangingWeight = $customHanging ?? (self::AVG_WHOLE_COW_HANGING_WEIGHT * self::SHARE_MULTIPLIERS[$share]);
        $pricePerLb = isset($options['pricePerLbHanging']) && is_numeric($options['pricePerLbHanging']) && (float) $options['pricePerLbHanging'] > 0.0
            ? (float) $options['pricePerLbHanging']
            : 6.20;
        $processingPerLb = isset($options['processingPerLb']) && is_numeric($options['processingPerLb']) && (float) $options['processingPerLb'] >= 0.0
            ? (float) $options['processingPerLb']
            : 1.00;
        $baseSlaughter = isset($options['baseSlaughterFee']) && is_numeric($options['baseSlaughterFee']) && (float) $options['baseSlaughterFee'] >= 0.0
            ? (float) $options['baseSlaughterFee']
            : 85.00;
        $killFee = isset($options['killFee']) && is_numeric($options['killFee']) && (float) $options['killFee'] >= 0.0
            ? (float) $options['killFee']
            : self::defaultKillFeeForShare($share, $baseSlaughter);
        $mealsPerWeek = isset($options['mealsPerWeek']) && is_numeric($options['mealsPerWeek'])
            ? max(1, (int) $options['mealsPerWeek'])
            : 4;

        $exactTakeHome = $hangingWeight * self::TAKE_HOME_RATIO;
        $takeHomeWeight = self::roundHalfUp($exactTakeHome);

        // Price breakdown matching calculator.ts::calculatePrice
        $meatCost = self::roundCents($hangingWeight * $pricePerLb);
        $processingCost = self::roundCents($hangingWeight * $processingPerLb);
        $killFeeRounded = self::roundCents($killFee);
        $totalCost = self::roundCents($meatCost + $processingCost + $killFeeRounded);
        $costPerPoundTakeHome = $exactTakeHome > 0.0 ? self::roundCents($totalCost / $exactTakeHome) : 0.0;
        $groceryComparison = $exactTakeHome * self::groceryMixPricePerLb();
        $grocerySavings = $groceryComparison - $totalCost;

        // Largest-remainder integer pound cut breakdown matching calculator.ts::calculateYield
        $keys = array_keys(self::CUT_BREAKDOWN);
        $shares = [];
        $floorTotal = 0;

        foreach ($keys as $index => $key) {
            $cut = self::CUT_BREAKDOWN[$key];
            $hundredths = $takeHomeWeight * self::roundHalfUp($cut['percent'] * 100.0);
            $wholePounds = intdiv($hundredths, 100);
            $remainder = $hundredths % 100;
            $shares[] = [
                'index'     => $index,
                'key'       => $key,
                'pounds'    => $wholePounds,
                'remainder' => $remainder,
            ];
            $floorTotal += $wholePounds;
        }

        $leftover = max(0, $takeHomeWeight - $floorTotal);
        $sorted = $shares;
        usort($sorted, static function (array $a, array $b): int {
            if ($b['remainder'] !== $a['remainder']) {
                return $b['remainder'] <=> $a['remainder'];
            }
            return $a['index'] <=> $b['index'];
        });

        $extraIndices = [];
        for ($i = 0; $i < $leftover && $i < count($sorted); $i++) {
            $extraIndices[$sorted[$i]['index']] = true;
        }

        $cuts = [];
        $totalGroceryValue = 0;
        $groundBeefPackages = 0;

        foreach ($keys as $index => $key) {
            $meta = self::CUT_BREAKDOWN[$key];
            $pounds = $shares[$index]['pounds'] + (isset($extraIndices[$index]) ? 1 : 0);
            $groceryValue = self::roundHalfUp($pounds * $meta['groceryPrice']);
            $totalGroceryValue += $groceryValue;
            if ($key === 'groundBeef') {
                $groundBeefPackages = $pounds;
            }
            $cuts[] = [
                'key'          => $key,
                'name'         => $meta['label'],
                'pounds'       => $pounds,
                'percent'      => self::roundHalfUp($meta['percent'] * 100.0),
                'description'  => $meta['description'],
                'groceryPrice' => $meta['groceryPrice'],
                'groceryValue' => $groceryValue,
            ];
        }

        $halfHanging = self::AVG_WHOLE_COW_HANGING_WEIGHT * self::SHARE_MULTIPLIERS['half'];
        $scale = $hangingWeight / $halfHanging;

        $freezer = $this->freezerSpace((float) $takeHomeWeight);
        $servings = $this->servings((float) $takeHomeWeight, $mealsPerWeek);

        return [
            'shareSize'          => $share,
            'shareLabel'         => self::SHARE_WEIGHTS[$share]['label'],
            'hangingWeight'      => self::roundHalfUp($hangingWeight),
            'exactHangingWeight' => $hangingWeight,
            'takeHomeWeight'     => $takeHomeWeight,
            'takeHomeRatio'      => self::TAKE_HOME_RATIO,
            'price'              => [
                'meatCost'             => $meatCost,
                'processingCost'       => $processingCost,
                'killFee'              => $killFeeRounded,
                'totalCost'            => $totalCost,
                'costPerPoundHanging'  => $pricePerLb,
                'costPerPoundTakeHome' => $costPerPoundTakeHome,
                'groceryComparison'    => self::roundHalfUp($groceryComparison),
                'grocerySavings'       => (int) round($grocerySavings, 0, PHP_ROUND_HALF_UP),
            ],
            'cuts'               => $cuts,
            'totalGroceryValue'  => $totalGroceryValue,
            'steakCount'         => [
                'min' => self::roundHalfUp(self::STEAKS_PER_HALF['min'] * $scale),
                'max' => self::roundHalfUp(self::STEAKS_PER_HALF['max'] * $scale),
            ],
            'roastCount'         => [
                'min' => self::roundHalfUp(self::ROASTS_PER_HALF['min'] * $scale),
                'max' => self::roundHalfUp(self::ROASTS_PER_HALF['max'] * $scale),
            ],
            'groundBeefPackages' => $groundBeefPackages,
            'freezer'            => $freezer,
            'servings'           => $servings,
            'disclaimer'         => self::DISCLAIMER,
        ];
    }

    /**
     * Compare all four bulk beef shares (`eighth`, `quarter`, `half`, `whole`) side-by-side.
     *
     * @param array<string, mixed> $options
     * @return array<int, array<string, mixed>>
     */
    public function compareShares(array $options = []): array
    {
        $sharedOptions = $options;
        unset($sharedOptions['hangingWeightLbs'], $sharedOptions['killFee']);

        $results = [];
        foreach (array_keys(self::SHARE_MULTIPLIERS) as $shareKey) {
            $results[] = $this->yield($shareKey, $sharedOptions);
        }

        return $results;
    }

    /**
     * Return all 8 USDA beef primal cuts matching beef-cuts-data.ts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function primalCuts(): array
    {
        return [
            [
                'id'               => 'chuck',
                'name'             => 'Chuck',
                'percentOfCarcass' => 26,
                'location'         => 'Shoulder & neck',
                'description'      => 'The largest primal - rich in collagen and fat. Best for braising and slow cooking. Source of most ground beef.',
                'subCuts'          => [
                    ['name' => 'Chuck Roast',      'quantity' => '4-6 roasts',    'cookingMethod' => 'Braise, slow cook'],
                    ['name' => 'Arm Roast',        'quantity' => '2-3 roasts',    'cookingMethod' => 'Braise, slow cook'],
                    ['name' => 'Flat Iron Steak',  'quantity' => '2-4 steaks',    'cookingMethod' => 'Grill, pan-sear'],
                    ['name' => 'Denver Steak',     'quantity' => '2-4 steaks',    'cookingMethod' => 'Grill, pan-sear'],
                    ['name' => 'Ground Chuck',     'quantity' => 'Bulk of grind', 'cookingMethod' => 'Burgers, tacos, anything'],
                ],
                'color'            => '#8B6F47',
                'labelColor'       => '#ffffff',
            ],
            [
                'id'               => 'rib',
                'name'             => 'Rib',
                'percentOfCarcass' => 9,
                'location'         => 'Upper back ribs',
                'description'      => 'Support muscles that do almost no work - hence the tenderness and marbling. Source of the most coveted steaks.',
                'subCuts'          => [
                    ['name' => 'Ribeye Steak',    'quantity' => '8-12 steaks',            'cookingMethod' => 'Grill, pan-sear'],
                    ['name' => 'Prime Rib Roast', 'quantity' => '1-2 roasts (OR steaks)', 'cookingMethod' => 'Slow roast, reverse sear'],
                    ['name' => 'Beef Back Ribs',  'quantity' => '2-4 racks',              'cookingMethod' => 'Smoke, braise'],
                ],
                'color'            => '#2D5F2D',
                'labelColor'       => '#ffffff',
            ],
            [
                'id'               => 'short-loin',
                'name'             => 'Short Loin',
                'percentOfCarcass' => 8,
                'location'         => 'Upper mid-back',
                'description'      => 'Source of the most expensive steakhouse cuts. Contains the NY strip and part of the tenderloin.',
                'subCuts'          => [
                    ['name' => 'NY Strip Steak', 'quantity' => '8-12 steaks',                   'cookingMethod' => 'Grill, pan-sear'],
                    ['name' => 'T-Bone Steak',   'quantity' => '6-8 steaks (OR strips + filets)', 'cookingMethod' => 'Grill'],
                    ['name' => 'Porterhouse',    'quantity' => '4-6 steaks (OR strips + filets)', 'cookingMethod' => 'Grill'],
                    ['name' => 'Filet Mignon',   'quantity' => '4-6 steaks (boneless option)',    'cookingMethod' => 'Pan-sear, grill'],
                ],
                'color'            => '#2D5F2D',
                'labelColor'       => '#ffffff',
            ],
            [
                'id'               => 'sirloin',
                'name'             => 'Sirloin',
                'percentOfCarcass' => 9,
                'location'         => 'Lower back / hip',
                'description'      => 'The transition between loin and leg. More flavorful than tenderloin, more affordable than ribeye.',
                'subCuts'          => [
                    ['name' => 'Top Sirloin Steak', 'quantity' => 'about 8 steaks', 'cookingMethod' => 'Grill, pan-sear'],
                    ['name' => 'Tri-Tip',           'quantity' => '1 roast',        'cookingMethod' => 'Grill whole, smoke'],
                    ['name' => 'Sirloin Tip Roast', 'quantity' => '1-2 roasts',     'cookingMethod' => 'Oven roast, braise'],
                    ['name' => 'Picanha / Coulotte','quantity' => '1 roast',        'cookingMethod' => 'Grill on skewers'],
                ],
                'color'            => '#2D5F2D',
                'labelColor'       => '#ffffff',
            ],
            [
                'id'               => 'round',
                'name'             => 'Round',
                'percentOfCarcass' => 22,
                'location'         => 'Hind leg',
                'description'      => 'The propulsion system - large, lean muscles. Prone to dryness if overcooked. Great for slow cooking and jerky.',
                'subCuts'          => [
                    ['name' => 'Top Round (London Broil)', 'quantity' => '2-3 roasts', 'cookingMethod' => 'Braise, slice thin'],
                    ['name' => 'Bottom Round (Rump Roast)','quantity' => '2-3 roasts', 'cookingMethod' => 'Braise, slow cook'],
                    ['name' => 'Eye of Round',             'quantity' => '1-2 roasts', 'cookingMethod' => 'Roast, deli slices, jerky'],
                    ['name' => 'Stew Meat',                'quantity' => '5-10 lbs',   'cookingMethod' => 'Stew, kabobs'],
                    ['name' => 'Ground Round',             'quantity' => 'Lean 90/10', 'cookingMethod' => 'Anything'],
                ],
                'color'            => '#8B6F47',
                'labelColor'       => '#ffffff',
            ],
            [
                'id'               => 'brisket',
                'name'             => 'Brisket',
                'percentOfCarcass' => 4,
                'location'         => 'Chest / pectoral',
                'description'      => 'The pectoral muscle, supporting 60% of standing weight. Extremely tough fast-cooked, impossibly tender smoked low and slow.',
                'subCuts'          => [
                    ['name' => 'Whole Packer Brisket', 'quantity' => '1 (8-14 lbs)',     'cookingMethod' => 'Smoke 10-14 hrs at 225°F'],
                    ['name' => 'Flat',                 'quantity' => 'Separated option', 'cookingMethod' => 'Braise, oven roast'],
                    ['name' => 'Point',                'quantity' => 'Separated option', 'cookingMethod' => 'Smoke, burnt ends'],
                ],
                'color'            => '#8B6F47',
                'labelColor'       => '#ffffff',
            ],
            [
                'id'               => 'plate',
                'name'             => 'Plate',
                'percentOfCarcass' => 8,
                'location'         => 'Belly (front)',
                'description'      => 'The belly of the forequarter, below the ribs. Source of short ribs and skirt steak - both cult favorites.',
                'subCuts'          => [
                    ['name' => 'Short Ribs',            'quantity' => '4-6 packs',          'cookingMethod' => 'Braise, smoke'],
                    ['name' => 'Skirt Steak (Inside)',  'quantity' => '1',                  'cookingMethod' => 'High heat, fajitas'],
                    ['name' => 'Skirt Steak (Outside)', 'quantity' => '1',                  'cookingMethod' => 'High heat, fajitas'],
                    ['name' => 'Hanger Steak',          'quantity' => '1/2 (one per animal)', 'cookingMethod' => 'Grill, do not overcook'],
                ],
                'color'            => '#CDA67E',
                'labelColor'       => '#2b2521',
            ],
            [
                'id'               => 'flank',
                'name'             => 'Flank',
                'percentOfCarcass' => 5,
                'location'         => 'Belly (rear)',
                'description'      => 'A single flat muscle from the belly. Lean, intensely beefy, and only one per half.',
                'subCuts'          => [
                    ['name' => 'Flank Steak', 'quantity' => '1 steak', 'cookingMethod' => 'Marinate, grill, slice against grain'],
                ],
                'color'            => '#CDA67E',
                'labelColor'       => '#2b2521',
            ],
        ];
    }

    /**
     * Render a self-contained responsive ranch/butcher Bulk Beef Share & Freezer Calculator HTML/JS block.
     *
     * @param array<string, mixed> $options
     */
    public function renderWidgetHtml(array $options = []): string
    {
        self::$instanceCounter++;
        $uid = 'hacc-craft-' . self::$instanceCounter;

        $title = isset($options['title']) && is_string($options['title']) && trim($options['title']) !== ''
            ? trim($options['title'])
            : 'Bulk Beef Share & Freezer Space Calculator';
        $defaultShare = isset($options['defaultShare']) && is_string($options['defaultShare'])
            ? self::normalizeShareSize($options['defaultShare'])
            : 'half';
        $hangingPrice = isset($options['hangingPricePerLb']) && is_numeric($options['hangingPricePerLb']) && (float) $options['hangingPricePerLb'] > 0.0
            ? (float) $options['hangingPricePerLb']
            : 6.20;
        $processingFee = isset($options['processingPerLb']) && is_numeric($options['processingPerLb']) && (float) $options['processingPerLb'] >= 0.0
            ? (float) $options['processingPerLb']
            : 1.00;
        $baseSlaughter = isset($options['slaughterFee']) && is_numeric($options['slaughterFee']) && (float) $options['slaughterFee'] >= 0.0
            ? (float) $options['slaughterFee']
            : 85.00;
        $theme = isset($options['theme']) && strtolower((string) $options['theme']) === 'dark'
            ? 'dark'
            : 'light';

        $est = $this->yield($defaultShare, [
            'pricePerLbHanging' => $hangingPrice,
            'processingPerLb'   => $processingFee,
            'baseSlaughterFee'  => $baseSlaughter,
        ]);

        $esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $exactHanging = (float) $est['exactHangingWeight'];
        $hangingStr = (floor($exactHanging) == $exactHanging)
            ? (string) (int) $exactHanging
            : rtrim(rtrim(number_format($exactHanging, 2, '.', ''), '0'), '.');

        $totalCost = (float) $est['price']['totalCost'];
        $totalFormatted = '$' . number_format($totalCost, (floor($totalCost) == $totalCost) ? 0 : 2);

        $tabsHtml = '';
        $tabDefs = [
            'eighth'  => ['label' => '1/8 Cow',   'hanging' => '87.5'],
            'quarter' => ['label' => '1/4 Cow',   'hanging' => '175'],
            'half'    => ['label' => '1/2 Cow',   'hanging' => '350'],
            'whole'   => ['label' => 'Whole Cow', 'hanging' => '700'],
        ];
        foreach ($tabDefs as $sKey => $sMeta) {
            $active = ($sKey === $defaultShare);
            $approx = (int) floor((float) $sMeta['hanging'] + 0.5);
            $tabsHtml .= sprintf(
                '<button type="button" class="hacc-cr-tab%s" data-hacc-cr-share="%s" data-hacc-cr-hanging="%s" aria-pressed="%s">'
                . '<strong>%s</strong><span>~%d lb hanging</span></button>',
                $active ? ' is-active' : '',
                $esc($sKey),
                $esc($sMeta['hanging']),
                $active ? 'true' : 'false',
                $esc($sMeta['label']),
                $approx
            );
        }

        $cutsHtml = '';
        foreach ($est['cuts'] as $cut) {
            $barWidth = max(10, ((int) $cut['percent']) * 2);
            $cutsHtml .= sprintf(
                '<div class="hacc-cr-cut"><div><strong>%s</strong> <small>(%d%%)</small><span>%s</span></div>'
                . '<div class="hacc-cr-bar"><i style="width:%d%%"></i></div>'
                . '<b data-hacc-cr-cut="%s">%d lbs</b></div>',
                $esc($cut['name']),
                (int) $cut['percent'],
                $esc($cut['description']),
                $barWidth,
                $esc($cut['key']),
                (int) $cut['pounds']
            );
        }

        $prefix = '';
        if (!self::$assetsEmitted) {
            self::$assetsEmitted = true;
            $prefix = $this->inlineAssets();
        }

        $countsStr = sprintf(
            '%d–%d steaks · %d–%d roasts · ~%d × 1-lb ground packs',
            (int) $est['steakCount']['min'],
            (int) $est['steakCount']['max'],
            (int) $est['roastCount']['min'],
            (int) $est['roastCount']['max'],
            (int) $est['groundBeefPackages']
        );

        return $prefix . sprintf(
            '<section id="%s" class="hacc-cr hacc-cr--%s" data-hacc-cr-widget="1" data-base-kill="%s" aria-label="%s">'
            . '<div class="hacc-cr-head"><div><span class="hacc-cr-eye">Ranch &amp; Butcher Share Planner</span><h3 class="hacc-cr-title">%s</h3></div>'
            . '<span class="hacc-cr-badge">62.5%% Packaged Yield</span></div>'
            . '<div class="hacc-cr-tabs">%s</div>'
            . '<div class="hacc-cr-inputs">'
            . '<label><span>Hanging Weight (lbs)</span><input type="number" min="25" max="1000" step="0.5" value="%s" data-hacc-cr-in="hanging"></label>'
            . '<label><span>Hanging Price ($/lb)</span><input type="number" min="0.5" max="100" step="0.05" value="%s" data-hacc-cr-in="price"></label>'
            . '<label><span>Processing ($/lb)</span><input type="number" min="0" max="20" step="0.05" value="%s" data-hacc-cr-in="proc"></label>'
            . '<label><span>Slaughter Fee ($)</span><input type="number" min="0" max="1000" step="0.25" value="%s" data-hacc-cr-in="kill"></label>'
            . '</div>'
            . '<div class="hacc-cr-kpis">'
            . '<div class="hacc-cr-kpi"><span>Packaged Take-Home</span><strong><em data-hacc-cr-out="takeHome">%d</em> lbs</strong><small data-hacc-cr-out="hangSub">from %d lbs hanging (62.5%%)</small></div>'
            . '<div class="hacc-cr-kpi"><span>Estimated Total Cost</span><strong data-hacc-cr-out="total">%s</strong><small data-hacc-cr-out="perLb">$%s / lb packaged take-home</small></div>'
            . '<div class="hacc-cr-kpi"><span>Freezer Space Needed</span><strong><em data-hacc-cr-out="chest">%d</em> cu ft chest</strong><small data-hacc-cr-out="upright">or %s (%.1f cu ft beef)</small></div>'
            . '</div>'
            . '<div class="hacc-cr-panel"><div class="hacc-cr-phead"><h4>Estimated Packaged Cut Breakdown</h4><span data-hacc-cr-out="counts">%s</span></div>%s</div>'
            . '<p class="hacc-cr-note">%s</p>'
            . '</section>',
            $esc($uid),
            $esc($theme),
            $esc(number_format($baseSlaughter, 2, '.', '')),
            $esc($title),
            $esc($title),
            $tabsHtml,
            $esc($hangingStr),
            $esc(number_format($hangingPrice, 2, '.', '')),
            $esc(number_format($processingFee, 2, '.', '')),
            $esc(number_format((float) $est['price']['killFee'], 2, '.', '')),
            (int) $est['takeHomeWeight'],
            (int) $est['hangingWeight'],
            $esc($totalFormatted),
            $esc(number_format((float) $est['price']['costPerPoundTakeHome'], 2)),
            (int) $est['freezer']['recommendedSize'],
            $esc($est['freezer']['uprightRecommendation']),
            (float) $est['freezer']['cubicFeetNeeded'],
            $esc($countsStr),
            $cutsHtml,
            $esc(self::DISCLAIMER)
        );
    }

    private function inlineAssets(): string
    {
        return <<<'HTML'
<style>
.hacc-cr{box-sizing:border-box;border-radius:14px;padding:20px 22px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;max-width:860px;line-height:1.45}
.hacc-cr *,.hacc-cr *::before,.hacc-cr *::after{box-sizing:border-box}
.hacc-cr--light{background:#FAF6F0;color:#241E19;border:1px solid #DFD4C3}
.hacc-cr--dark{background:#1A2822;color:#FAF6F0;border:1px solid rgba(205,166,126,.34)}
.hacc-cr-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:14px}
.hacc-cr-eye{display:block;font-size:.72rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:#8B6F47}
.hacc-cr--dark .hacc-cr-eye{color:#CDA67E}
.hacc-cr-title{margin:2px 0 0;font-family:Georgia,"Times New Roman",serif;font-size:1.3rem;color:#2D4A3E}
.hacc-cr--dark .hacc-cr-title{color:#FAF6F0}
.hacc-cr-badge{font-size:.74rem;font-weight:700;padding:4px 10px;border-radius:999px;background:rgba(45,74,62,.1);color:#2D4A3E;border:1px solid rgba(45,74,62,.24)}
.hacc-cr--dark .hacc-cr-badge{background:rgba(205,166,126,.14);color:#EAD3B8;border-color:rgba(205,166,126,.36)}
.hacc-cr-tabs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-bottom:14px}
@media(max-width:560px){.hacc-cr-tabs{grid-template-columns:repeat(2,minmax(0,1fr))}}
.hacc-cr-tab{appearance:none;border:1px solid #D8CCBA;background:#FFF;color:#2C2520;border-radius:10px;padding:8px 6px;cursor:pointer;text-align:center}
.hacc-cr--dark .hacc-cr-tab{background:#23362E;border-color:rgba(205,166,126,.25);color:#EFE8DC}
.hacc-cr-tab.is-active{background:#2D4A3E;border-color:#2D4A3E;color:#FAF6F0}
.hacc-cr--dark .hacc-cr-tab.is-active{background:#8B6F47;border-color:#CDA67E;color:#FFF}
.hacc-cr-tab strong{display:block;font-size:.88rem}
.hacc-cr-tab span{display:block;font-size:.72rem;opacity:.82}
.hacc-cr-inputs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:14px}
@media(max-width:680px){.hacc-cr-inputs{grid-template-columns:repeat(2,minmax(0,1fr))}}
.hacc-cr-inputs label span{display:block;font-size:.75rem;font-weight:600;margin-bottom:4px}
.hacc-cr-inputs input{width:100%;padding:7px 9px;border-radius:8px;border:1px solid #CFC1AC;background:#FFF;color:#241E19;font-size:.9rem;font-weight:600}
.hacc-cr--dark .hacc-cr-inputs input{background:#131E19;border-color:rgba(205,166,126,.35);color:#FAF6F0}
.hacc-cr-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:14px}
@media(max-width:680px){.hacc-cr-kpis{grid-template-columns:1fr}}
.hacc-cr-kpi{background:#FFF;border:1px solid #E2D7C7;border-radius:10px;padding:12px 14px}
.hacc-cr--dark .hacc-cr-kpi{background:#23362E;border-color:rgba(205,166,126,.24)}
.hacc-cr-kpi span{display:block;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#8B6F47}
.hacc-cr--dark .hacc-cr-kpi span{color:#CDA67E}
.hacc-cr-kpi strong{display:block;font-size:1.32rem;font-weight:800;color:#2D4A3E;margin:3px 0 2px}
.hacc-cr--dark .hacc-cr-kpi strong{color:#FFF}
.hacc-cr-kpi em{font-style:normal}
.hacc-cr-kpi small{display:block;font-size:.75rem;opacity:.8}
.hacc-cr-panel{background:#FFF;border:1px solid #E2D7C7;border-radius:10px;padding:13px 15px;margin-bottom:10px}
.hacc-cr--dark .hacc-cr-panel{background:#23362E;border-color:rgba(205,166,126,.24)}
.hacc-cr-phead{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:8px;margin-bottom:10px}
.hacc-cr-phead h4{margin:0;font-size:.95rem;color:#2D4A3E}
.hacc-cr--dark .hacc-cr-phead h4{color:#FAF6F0}
.hacc-cr-phead span{font-size:.77rem;font-weight:600;color:#8B6F47}
.hacc-cr--dark .hacc-cr-phead span{color:#DFC09C}
.hacc-cr-cut{display:grid;grid-template-columns:minmax(150px,1.3fr) 1fr auto;align-items:center;gap:10px;padding:4px 0;font-size:.85rem}
@media(max-width:560px){.hacc-cr-cut{grid-template-columns:1fr auto}.hacc-cr-bar{display:none}}
.hacc-cr-cut span{display:block;font-size:.73rem;opacity:.75}
.hacc-cr-bar{height:8px;border-radius:999px;background:rgba(139,111,71,.16);overflow:hidden}
.hacc-cr-bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#2D4A3E,#8B6F47)}
.hacc-cr--dark .hacc-cr-bar i{background:linear-gradient(90deg,#CDA67E,#8B6F47)}
.hacc-cr-note{margin:6px 0 0;font-size:.73rem;opacity:.76}
</style>
<script>
(function(){
  var CUTS=[{k:"groundBeef",p:40},{k:"steaks",p:20},{k:"roasts",p:20},{k:"otherCuts",p:12},{k:"bonesAndOrgans",p:8}];
  var FREEZERS=[5,7,10,14,18,22];
  function rc(v){if(!isFinite(v)||v===0)return 0;var s=v<0?-1:1,p=Math.abs(v).toExponential(14).split("e");return(s*Math.floor(Number(p[0]+"e"+(Number(p[1])+2))+0.5))/100}
  function dk(sh,b){return sh==="eighth"?rc(b/8):(sh==="quarter"?rc(b/4):rc(b))}
  function alloc(lbs){
    var sh=CUTS.map(function(c,i){var h=lbs*c.p;return{i:i,k:c.k,w:Math.floor(h/100),r:h%100}});
    var left=Math.max(0,lbs-sh.reduce(function(a,x){return a+x.w},0));
    var ord=sh.slice().sort(function(a,b){return(b.r-a.r)||(a.i-b.i)}),ex={};
    for(var i=0;i<left&&i<ord.length;i++)ex[ord[i].i]=true;
    var out={};sh.forEach(function(x){out[x.k]=x.w+(ex[x.i]?1:0)});return out;
  }
  function mount(root){
    if(root.dataset.bound)return;root.dataset.bound="1";
    var baseKill=parseFloat(root.getAttribute("data-base-kill")||"85")||85,killEdited=false;
    var tabs=root.querySelectorAll("[data-hacc-cr-share]");
    var inH=root.querySelector('[data-hacc-cr-in="hanging"]'),inP=root.querySelector('[data-hacc-cr-in="price"]'),inPr=root.querySelector('[data-hacc-cr-in="proc"]'),inK=root.querySelector('[data-hacc-cr-in="kill"]');
    function out(k,v){var e=root.querySelector('[data-hacc-cr-out="'+k+'"]');if(e)e.textContent=v}
    function calc(){
      var h=parseFloat(inH.value),p=parseFloat(inP.value),pr=parseFloat(inPr.value),k=parseFloat(inK.value);
      if(!isFinite(h)||h<=0||!isFinite(p)||p<=0)return;
      if(!isFinite(pr)||pr<0)pr=0;if(!isFinite(k)||k<0)k=0;
      var exTh=h*0.625,th=Math.round(exTh),tot=rc(rc(h*p)+rc(h*pr)+rc(k)),perLb=exTh>0?rc(tot/exTh):0;
      var cu=th/35,buf=cu*1.2,rMin=Math.ceil(buf),ch=22;
      for(var i=0;i<FREEZERS.length;i++){if(FREEZERS[i]>=rMin){ch=FREEZERS[i];break}}
      ch=Math.max(rMin,ch);
      var uMin=Math.max(ch+1,Math.ceil(buf/0.85),Math.ceil(buf)+1),uMax=uMin+2;
      var uTxt=uMin>21?(uMin+"-"+uMax+" cu ft total upright capacity"):(uMin+"-"+uMax+" cu ft upright freezer");
      out("takeHome",String(th));out("hangSub","from "+Math.round(h)+" lbs hanging (62.5%)");
      var hc=Math.floor(tot)!==tot;
      out("total","$"+tot.toLocaleString("en-US",{minimumFractionDigits:hc?2:0,maximumFractionDigits:hc?2:0}));
      out("perLb","$"+perLb.toFixed(2)+" / lb packaged take-home");
      out("chest",String(ch));out("upright","or "+uTxt+" ("+(Math.round(cu*10)/10).toFixed(1)+" cu ft beef)");
      var cp=alloc(th);Object.keys(cp).forEach(function(key){var e=root.querySelector('[data-hacc-cr-cut="'+key+'"]');if(e)e.textContent=cp[key]+" lbs"});
      var sc=h/350;
      out("counts",Math.round(30*sc)+"–"+Math.round(40*sc)+" steaks · "+Math.round(10*sc)+"–"+Math.round(14*sc)+" roasts · ~"+cp.groundBeef+" × 1-lb ground packs");
    }
    for(var i=0;i<tabs.length;i++){
      tabs[i].addEventListener("click",function(){
        var b=this,sh=b.getAttribute("data-hacc-cr-share")||"half";
        for(var j=0;j<tabs.length;j++){var a=tabs[j]===b;tabs[j].classList.toggle("is-active",a);tabs[j].setAttribute("aria-pressed",a?"true":"false")}
        inH.value=b.getAttribute("data-hacc-cr-hanging")||"350";
        if(!killEdited)inK.value=dk(sh,baseKill).toFixed(2);
        calc();
      });
    }
    inK.addEventListener("input",function(){killEdited=true;calc()});
    inH.addEventListener("input",calc);inP.addEventListener("input",calc);inPr.addEventListener("input",calc);
  }
  function boot(){var l=document.querySelectorAll("[data-hacc-cr-widget]");for(var i=0;i<l.length;i++)mount(l[i])}
  if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",boot)}else{boot()}
})();
</script>
HTML;
    }
}
