# Half a Cow Club Beef Calculator for Craft CMS

Add an offline, deterministic **Bulk Beef Share, Packaged Yield, Cut Breakdown & Freezer Space Calculator** widget and Twig planning variable (`craft.halfACowClub`) to any Craft CMS 4 (`^4.4.0`) or Craft CMS 5 (`^5.0.0`) ranch, family farm, custom butcher shop, co-op, or food publication site.

Runs 100% locally in PHP and vanilla JavaScript with zero external network calls, zero third-party CDNs, and zero tracking scripts.

## Requirements

- Craft CMS `^4.4.0 || ^5.0.0`
- PHP `^8.0.2`

## Installation

```bash
composer require halfacowclub/craft-half-a-cow-club
php craft plugin/install half-a-cow-club
```

## Twig Usage

### 1. Interactive Bulk Beef Share & Freezer Calculator Widget

```twig
{# Default 1/2 Cow calculator in Warm Ranch Cream (#FAF6F0 / #2D4A3E) theme #}
{{ craft.halfACowClub.widget() }}

{# Customized ranch defaults #}
{{ craft.halfACowClub.widget({
    title: 'Estimate Your Ranch Beef Share & Freezer Space',
    defaultShare: 'quarter',
    hangingPricePerLb: 6.20,
    processingPerLb: 1.00,
    slaughterFee: 85.00,
    theme: 'light'
}) }}
```

### 2. Server-Side Twig Calculations (`craft.halfACowClub`)

```twig
{# Single share yield, cost, cut weights & freezer breakdown #}
{% set half = craft.halfACowClub.yield('half', {
    pricePerLbHanging: 6.20,
    processingPerLb: 1.00
}) %}
<p>{{ half.hangingWeight }} lbs hanging -> {{ half.takeHomeWeight }} lbs packaged (${{ half.price.totalCost|number_format(0) }})</p>
<p>Recommended freezer: {{ half.freezer.recommendedSize }} cu ft chest ({{ half.freezer.uprightRecommendation }})</p>

{# Standalone freezer sizing for any packaged beef weight #}
{% set freezer = craft.halfACowClub.freezerSpace(219) %}
<p>{{ freezer.cubicFeetNeeded }} cu ft beef -> {{ freezer.recommendedSize }} cu ft chest freezer</p>

{# Side-by-side comparison across 1/8, 1/4, 1/2, and Whole Cow #}
{% for share in craft.halfACowClub.compareShares({ pricePerLbHanging: 6.20 }) %}
  <div>{{ share.shareLabel }}: {{ share.takeHomeWeight }} lbs packaged · ${{ share.price.totalCost|number_format(2) }}</div>
{% endfor %}

{# 8 USDA Beef Primal Cuts & Sub-Cuts #}
{% for primal in craft.halfACowClub.primalCuts() %}
  <h4>{{ primal.name }} ({{ primal.percentOfCarcass }}%) — {{ primal.location }}</h4>
{% endfor %}
```

## About & Disclaimer

Maintained by [Half a Cow Club](https://halfacowclub.com/) (operated by Known by One, LLC), a free US directory and planning toolkit for buying eighth, quarter, half, or whole cows directly from local farms, ranches, butchers, and co-ops. Half a Cow Club does not sell meat directly. Calculator outputs are indicative planning estimates, not quotes or guarantees of yield, pricing, storage safety, or supplier availability.

- Website: https://halfacowclub.com/
- Live Bulk Beef Calculators: https://halfacowclub.com/calculators
- Developer Documentation: https://halfacowclub.com/developers
- License: MIT
