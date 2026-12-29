<?php

namespace App\Services;

/**
 * World regions for Capacity Atlas, worked out from a plant's country.
 * Country names are matched loosely (case, accents, "The", common short forms).
 */
class CapacityRegions
{
    public const OTHER = 'Other';

    /** Display order on the website. */
    public const ORDER = ['Asia-Pacific', 'South Asia', 'Middle East', 'Europe', 'Russia & Central Asia', 'North America', 'Latin America', 'Africa', self::OTHER];

    protected const MAP = [
        'Asia-Pacific' => ['China', 'Hong Kong', 'Macau', 'Taiwan', 'Japan', 'South Korea', 'North Korea', 'Mongolia', 'Singapore', 'Malaysia', 'Thailand',
            'Indonesia', 'Philippines', 'Vietnam', 'Myanmar', 'Cambodia', 'Laos', 'Brunei', 'Timor-Leste', 'Australia', 'New Zealand', 'Papua New Guinea', 'Fiji'],
        'South Asia' => ['India', 'Pakistan', 'Bangladesh', 'Sri Lanka', 'Nepal', 'Bhutan', 'Maldives', 'Afghanistan'],
        'Middle East' => ['Saudi Arabia', 'United Arab Emirates', 'Qatar', 'Kuwait', 'Oman', 'Bahrain', 'Iran', 'Iraq', 'Israel', 'Jordan', 'Lebanon',
            'Syria', 'Yemen', 'Palestine'],
        'Europe' => ['Germany', 'France', 'United Kingdom', 'Italy', 'Spain', 'Portugal', 'Netherlands', 'Belgium', 'Luxembourg', 'Switzerland', 'Austria',
            'Ireland', 'Denmark', 'Norway', 'Sweden', 'Finland', 'Iceland', 'Poland', 'Czech Republic', 'Slovakia', 'Hungary', 'Romania', 'Bulgaria',
            'Greece', 'Croatia', 'Slovenia', 'Serbia', 'Bosnia and Herzegovina', 'Montenegro', 'North Macedonia', 'Albania', 'Kosovo', 'Estonia', 'Latvia',
            'Lithuania', 'Ukraine', 'Belarus', 'Moldova', 'Malta', 'Cyprus', 'Turkey'],
        'Russia & Central Asia' => ['Russia', 'Kazakhstan', 'Uzbekistan', 'Turkmenistan', 'Kyrgyzstan', 'Tajikistan', 'Azerbaijan', 'Georgia', 'Armenia'],
        'North America' => ['United States', 'Canada', 'Mexico'],
        'Latin America' => ['Brazil', 'Argentina', 'Chile', 'Colombia', 'Peru', 'Venezuela', 'Ecuador', 'Bolivia', 'Paraguay', 'Uruguay', 'Guyana', 'Suriname',
            'Trinidad and Tobago', 'Cuba', 'Dominican Republic', 'Puerto Rico', 'Jamaica', 'Guatemala', 'Honduras', 'El Salvador', 'Nicaragua', 'Costa Rica', 'Panama'],
        'Africa' => ['Egypt', 'Algeria', 'Morocco', 'Tunisia', 'Libya', 'Sudan', 'Nigeria', 'Ghana', 'Ivory Coast', 'Senegal', 'Cameroon', 'Angola',
            'South Africa', 'Kenya', 'Ethiopia', 'Tanzania', 'Uganda', 'Mozambique', 'Zambia', 'Zimbabwe', 'Botswana', 'Namibia', 'Gabon', 'Congo',
            'Democratic Republic of the Congo', 'Equatorial Guinea', 'Mauritius', 'Madagascar', 'Rwanda', 'Benin', 'Togo', 'Mali', 'Burkina Faso', 'Niger'],
    ];

    protected const ALIASES = [
        'usa' => 'United States', 'us' => 'United States', 'u.s.' => 'United States', 'u.s.a.' => 'United States', 'united states of america' => 'United States', 'america' => 'United States',
        'uk' => 'United Kingdom', 'u.k.' => 'United Kingdom', 'great britain' => 'United Kingdom', 'britain' => 'United Kingdom', 'england' => 'United Kingdom', 'scotland' => 'United Kingdom', 'wales' => 'United Kingdom',
        'uae' => 'United Arab Emirates', 'u.a.e.' => 'United Arab Emirates', 'emirates' => 'United Arab Emirates',
        'korea' => 'South Korea', 'republic of korea' => 'South Korea', 'korea, republic of' => 'South Korea', 'korea republic' => 'South Korea',
        'prc' => 'China', "people's republic of china" => 'China', 'mainland china' => 'China', 'chinese taipei' => 'Taiwan',
        'czechia' => 'Czech Republic', 'russian federation' => 'Russia', 'turkiye' => 'Turkey', 'viet nam' => 'Vietnam',
        "cote d'ivoire" => 'Ivory Coast', 'burma' => 'Myanmar', 'holland' => 'Netherlands', 'the netherlands' => 'Netherlands',
        'ksa' => 'Saudi Arabia', 'kingdom of saudi arabia' => 'Saudi Arabia', 'iran, islamic republic of' => 'Iran', 'macedonia' => 'North Macedonia',
        'drc' => 'Democratic Republic of the Congo', 'dr congo' => 'Democratic Republic of the Congo', 'republic of the congo' => 'Congo',
    ];

    protected static ?array $index = null;

    /** Region of a country, or "Other" when the country is not known. */
    public static function of(string $country): string
    {
        return static::lookup($country)[1] ?? self::OTHER;
    }

    /** Standard spelling of a known country, or null. */
    public static function canonical(string $country): ?string
    {
        return static::lookup($country)[0] ?? null;
    }

    protected static function lookup(string $country): ?array
    {
        if (static::$index === null) {
            static::$index = [];
            foreach (self::MAP as $region => $countries) {
                foreach ($countries as $c) {
                    static::$index[static::key($c)] = [$c, $region];
                }
            }
            foreach (self::ALIASES as $alias => $c) {
                static::$index[static::key($alias)] = static::$index[static::key($c)];
            }
        }
        return static::$index[static::key($country)] ?? null;
    }

    protected static function key(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['ü' => 'u', 'ç' => 'c', 'ô' => 'o', 'é' => 'e', 'í' => 'i', 'ã' => 'a', '’' => "'"]);
        $s = preg_replace('/^the\s+/', '', $s);
        return preg_replace('/\s+/', ' ', $s);
    }
}
