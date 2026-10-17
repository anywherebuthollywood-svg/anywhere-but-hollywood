<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_disc_label_max() {
	return 40;
}

function abh_disc_discs_max() {
	return 200;
}

/**
 * Longest a box-set name may be. A set's name is a product title — "Godzilla:
 * The Showa-Era Films, 1954–1975" — so it gets more room than a label and less
 * than the discs note.
 *
 * @return int
 */
function abh_disc_set_max() {
	return 120;
}

function abh_disc_year_min() {
	return 1950;
}

function abh_disc_year_max() {
	return (int) gmdate( "Y" ) + 1;
}

function abh_disc_countries() {
	static $list = null;
	if ( $list !== null ) {
		return $list;
	}
	$list = array(
		"AF" => "Afghanistan",
		"AL" => "Albania",
		"DZ" => "Algeria",
		"AD" => "Andorra",
		"AO" => "Angola",
		"AG" => "Antigua and Barbuda",
		"AR" => "Argentina",
		"AM" => "Armenia",
		"AU" => "Australia",
		"AT" => "Austria",
		"AZ" => "Azerbaijan",
		"BS" => "Bahamas",
		"BH" => "Bahrain",
		"BD" => "Bangladesh",
		"BB" => "Barbados",
		"BY" => "Belarus",
		"BE" => "Belgium",
		"BZ" => "Belize",
		"BJ" => "Benin",
		"BT" => "Bhutan",
		"BO" => "Bolivia",
		"BA" => "Bosnia and Herzegovina",
		"BW" => "Botswana",
		"BR" => "Brazil",
		"BN" => "Brunei",
		"BG" => "Bulgaria",
		"BF" => "Burkina Faso",
		"BI" => "Burundi",
		"KH" => "Cambodia",
		"CM" => "Cameroon",
		"CA" => "Canada",
		"CV" => "Cape Verde",
		"CF" => "Central African Republic",
		"TD" => "Chad",
		"CL" => "Chile",
		"CN" => "China",
		"CO" => "Colombia",
		"KM" => "Comoros",
		"CG" => "Congo",
		"CD" => "Congo (DRC)",
		"CR" => "Costa Rica",
		"CI" => "Côte d’Ivoire",
		"HR" => "Croatia",
		"CU" => "Cuba",
		"CY" => "Cyprus",
		"CZ" => "Czechia",
		"DK" => "Denmark",
		"DJ" => "Djibouti",
		"DM" => "Dominica",
		"DO" => "Dominican Republic",
		"EC" => "Ecuador",
		"EG" => "Egypt",
		"SV" => "El Salvador",
		"GQ" => "Equatorial Guinea",
		"ER" => "Eritrea",
		"EE" => "Estonia",
		"SZ" => "Eswatini",
		"ET" => "Ethiopia",
		"FJ" => "Fiji",
		"FI" => "Finland",
		"FR" => "France",
		"GA" => "Gabon",
		"GM" => "Gambia",
		"GE" => "Georgia",
		"DE" => "Germany",
		"GH" => "Ghana",
		"GR" => "Greece",
		"GD" => "Grenada",
		"GT" => "Guatemala",
		"GN" => "Guinea",
		"GW" => "Guinea-Bissau",
		"GY" => "Guyana",
		"HT" => "Haiti",
		"HN" => "Honduras",
		"HK" => "Hong Kong",
		"HU" => "Hungary",
		"IS" => "Iceland",
		"IN" => "India",
		"ID" => "Indonesia",
		"IR" => "Iran",
		"IQ" => "Iraq",
		"IE" => "Ireland",
		"IL" => "Israel",
		"IT" => "Italy",
		"JM" => "Jamaica",
		"JP" => "Japan",
		"JO" => "Jordan",
		"KZ" => "Kazakhstan",
		"KE" => "Kenya",
		"KI" => "Kiribati",
		"KW" => "Kuwait",
		"KG" => "Kyrgyzstan",
		"LA" => "Laos",
		"LV" => "Latvia",
		"LB" => "Lebanon",
		"LS" => "Lesotho",
		"LR" => "Liberia",
		"LY" => "Libya",
		"LI" => "Liechtenstein",
		"LT" => "Lithuania",
		"LU" => "Luxembourg",
		"MO" => "Macao",
		"MG" => "Madagascar",
		"MW" => "Malawi",
		"MY" => "Malaysia",
		"MV" => "Maldives",
		"ML" => "Mali",
		"MT" => "Malta",
		"MH" => "Marshall Islands",
		"MR" => "Mauritania",
		"MU" => "Mauritius",
		"MX" => "Mexico",
		"FM" => "Micronesia",
		"MD" => "Moldova",
		"MC" => "Monaco",
		"MN" => "Mongolia",
		"ME" => "Montenegro",
		"MA" => "Morocco",
		"MZ" => "Mozambique",
		"MM" => "Myanmar",
		"NA" => "Namibia",
		"NR" => "Nauru",
		"NP" => "Nepal",
		"NL" => "Netherlands",
		"NZ" => "New Zealand",
		"NI" => "Nicaragua",
		"NE" => "Niger",
		"NG" => "Nigeria",
		"KP" => "North Korea",
		"MK" => "North Macedonia",
		"NO" => "Norway",
		"OM" => "Oman",
		"PK" => "Pakistan",
		"PW" => "Palau",
		"PS" => "Palestine",
		"PA" => "Panama",
		"PG" => "Papua New Guinea",
		"PY" => "Paraguay",
		"PE" => "Peru",
		"PH" => "Philippines",
		"PL" => "Poland",
		"PT" => "Portugal",
		"PR" => "Puerto Rico",
		"QA" => "Qatar",
		"RO" => "Romania",
		"RU" => "Russia",
		"RW" => "Rwanda",
		"KN" => "Saint Kitts and Nevis",
		"LC" => "Saint Lucia",
		"VC" => "Saint Vincent and the Grenadines",
		"WS" => "Samoa",
		"SM" => "San Marino",
		"ST" => "São Tomé and Príncipe",
		"SA" => "Saudi Arabia",
		"SN" => "Senegal",
		"RS" => "Serbia",
		"SC" => "Seychelles",
		"SL" => "Sierra Leone",
		"SG" => "Singapore",
		"SK" => "Slovakia",
		"SI" => "Slovenia",
		"SB" => "Solomon Islands",
		"SO" => "Somalia",
		"ZA" => "South Africa",
		"KR" => "South Korea",
		"SS" => "South Sudan",
		"ES" => "Spain",
		"LK" => "Sri Lanka",
		"SD" => "Sudan",
		"SR" => "Suriname",
		"SE" => "Sweden",
		"CH" => "Switzerland",
		"SY" => "Syria",
		"TW" => "Taiwan",
		"TJ" => "Tajikistan",
		"TZ" => "Tanzania",
		"TH" => "Thailand",
		"TL" => "Timor-Leste",
		"TG" => "Togo",
		"TO" => "Tonga",
		"TT" => "Trinidad and Tobago",
		"TN" => "Tunisia",
		"TR" => "Turkey",
		"TM" => "Turkmenistan",
		"TV" => "Tuvalu",
		"UG" => "Uganda",
		"UA" => "Ukraine",
		"AE" => "United Arab Emirates",
		"GB" => "United Kingdom",
		"US" => "United States",
		"UY" => "Uruguay",
		"UZ" => "Uzbekistan",
		"VU" => "Vanuatu",
		"VA" => "Vatican City",
		"VE" => "Venezuela",
		"VN" => "Vietnam",
		"YE" => "Yemen",
		"ZM" => "Zambia",
		"ZW" => "Zimbabwe",
	);
	asort( $list, SORT_STRING );
	return $list;
}

function abh_disc_country_aliases() {
	return array(
		"us"                          => "US",
		"usa"                         => "US",
		"u.s."                        => "US",
		"u.s.a."                      => "US",
		"united states of america"    => "US",
		"uk"                          => "GB",
		"u.k."                        => "GB",
		"great britain"               => "GB",
		"britain"                     => "GB",
		"england"                     => "GB",
		"scotland"                    => "GB",
		"wales"                       => "GB",
		"korea"                       => "KR",
		"south korea"                 => "KR",
		"republic of korea"           => "KR",
		"dprk"                        => "KP",
		"holland"                     => "NL",
		"the netherlands"             => "NL",
		"czech republic"              => "CZ",
		"czechia"                     => "CZ",
		"russia"                      => "RU",
		"russian federation"          => "RU",
		"viet nam"                    => "VN",
		"hong kong sar"               => "HK",
		"macau"                       => "MO",
		"uae"                         => "AE",
		"u.a.e."                      => "AE",
		"taiwan, province of china"   => "TW",
		"republic of china"           => "TW",
		"iran, islamic republic of"   => "IR",
		"syria"                       => "SY",
		"ivory coast"                 => "CI",
		"cote divoire"                => "CI",
		"côte d'ivoire"               => "CI",
	);
}

function abh_disc_match_country( $value ) {
	$value = trim( (string) $value );
	if ( $value === "" || strtoupper( $value ) === "XX" || strcasecmp( $value, "Unknown" ) === 0 || strcasecmp( $value, "N/A" ) === 0 ) {
		return "";
	}
	$countries = abh_disc_countries();
	$code      = strtoupper( $value );
	if ( strlen( $code ) === 2 && isset( $countries[ $code ] ) ) {
		return $code;
	}
	$norm = strtolower( $value );
	$norm = str_replace( array( "’", "`" ), "'", $norm );
	$norm = preg_replace( "/\s+/", " ", $norm );
	foreach ( $countries as $iso => $name ) {
		if ( strtolower( $name ) === $norm ) {
			return $iso;
		}
	}
	$aliases = abh_disc_country_aliases();
	if ( isset( $aliases[ $norm ] ) ) {
		return $aliases[ $norm ];
	}
	$stripped = str_replace( array( ".", "'" ), "", $norm );
	if ( isset( $aliases[ $stripped ] ) ) {
		return $aliases[ $stripped ];
	}
	return "";
}

function abh_disc_country_label( $stored ) {
	$stored = trim( (string) $stored );
	if ( $stored === "" ) {
		return "";
	}
	$countries = abh_disc_countries();
	$code      = abh_disc_match_country( $stored );
	if ( $code === "" ) {
		return "";
	}
	if ( isset( $countries[ $code ] ) ) {
		return $countries[ $code ];
	}
	return $stored;
}

function abh_disc_regions() {
	return array(
		"free"    => "Region free",
		"dvd-0"   => "DVD 0",
		"dvd-1"   => "DVD 1",
		"dvd-2"   => "DVD 2",
		"dvd-3"   => "DVD 3",
		"dvd-4"   => "DVD 4",
		"dvd-5"   => "DVD 5",
		"dvd-6"   => "DVD 6",
		"bd-a"    => "Blu-ray A",
		"bd-b"    => "Blu-ray B",
		"bd-c"    => "Blu-ray C",
		"bd-abc"  => "Blu-ray ABC",
		"ntsc"    => "NTSC",
		"pal"     => "PAL",
	);
}

function abh_disc_match_region( $value ) {
	$value = trim( (string) $value );
	if ( $value === "" ) {
		return "";
	}
	$regions = abh_disc_regions();
	$key     = sanitize_key( $value );
	if ( isset( $regions[ $key ] ) ) {
		return $key;
	}
	$raw = strtoupper( preg_replace( "/\s+/", "", $value ) );
	$map = array(
		"FREE"         => "free",
		"REGIONFREE"   => "free",
		"REGION-FREE"  => "free",
		"0"            => "dvd-0",
		"1"            => "dvd-1",
		"2"            => "dvd-2",
		"3"            => "dvd-3",
		"4"            => "dvd-4",
		"5"            => "dvd-5",
		"6"            => "dvd-6",
		"A"            => "bd-a",
		"B"            => "bd-b",
		"C"            => "bd-c",
		"ABC"          => "bd-abc",
		"NTSC"         => "ntsc",
		"PAL"          => "pal",
	);
	return isset( $map[ $raw ] ) ? $map[ $raw ] : "";
}

/**
 * The countries that share a disc region, one row per region.
 *
 * Only countries listed in abh_disc_countries() are named, and only where the
 * region is settled: a country that is left out has no region on file, which is
 * not the same as a country whose discs are region free. The table is here to
 * catch the obvious contradiction, a United States pressing offered as Region 2,
 * and nothing finer than that.
 *
 * DVD is the 1996 map: the United States, Canada, and Puerto Rico are 1, Japan
 * and most of Europe are 2, Hong Kong and South Korea are 3, and Mexico is 1 and
 * 4 both. Blu-ray is looser: the Americas and East Asia share A, Europe and the
 * Commonwealth are B, and Africa is reached by a European and an Asian pressing
 * at once, so the continent is listed under B and C and a claim of either stands.
 *
 * @return array[] Each row: kind (dvd|bd), region key, space-separated ISO codes.
 */
function abh_disc_region_groups() {
	// The continent on one line. The same countries are region 5 on DVD and
	// arrive on Blu-ray as B and as C, so they are named once and used three
	// times rather than drifting apart across three lists.
	$africa = "DZ AO BJ BW BF BI CM CV CF TD KM CG CD CI DJ EG GQ ER SZ ET GA GM GH GN GW KE LR LY MG MW ML MR MU MA MZ NE NG RW ST SN SC SL SO SD SS TZ TG TN UG ZM ZW";
	return array(
		array( "kind" => "dvd", "region" => "dvd-1", "countries" => "US CA PR" ),
		array( "kind" => "dvd", "region" => "dvd-2", "countries" => "AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE GB CH NO IS LI AD MC SM VA JP EG IL TR SA AE QA KW BH OM JO LB SY IQ IR YE ZA LS SZ" ),
		array( "kind" => "dvd", "region" => "dvd-3", "countries" => "HK MO TW KR TH VN MY SG ID PH KH LA MM BN" ),
		array( "kind" => "dvd", "region" => "dvd-4", "countries" => "AU NZ MX AR BO BR CL CO CR CU DO EC SV GT HN HT JM NI PA PE PY UY VE TT BB BS BZ GD GY SR AG DM KN LC VC FJ PG WS TO VU SB" ),
		array( "kind" => "dvd", "region" => "dvd-5", "countries" => $africa . " IN PK BD LK NP BT MV AF RU UA BY MD GE AM AZ KZ UZ TM KG TJ MN KP" ),
		array( "kind" => "dvd", "region" => "dvd-6", "countries" => "CN" ),
		array( "kind" => "bd", "region" => "bd-a", "countries" => "US CA PR MX AR BO BR CL CO CR CU DO EC SV GT HN HT JM NI PA PE PY UY VE TT BB BS BZ GD GY SR AG DM KN LC VC JP HK MO TW KR TH VN MY SG ID PH KH LA MM BN" ),
		array( "kind" => "bd", "region" => "bd-b", "countries" => "AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE GB CH NO IS LI AD MC SM VA AU NZ FJ PG WS TO VU SB IL TR SA AE QA KW BH OM JO LB SY IQ IR YE ZA LS SZ " . $africa ),
		// Southern Africa is reached as B through Europe and as C through Asia,
		// so both keys stand for it; the rest of the continent is in $africa.
		array( "kind" => "bd", "region" => "bd-c", "countries" => "CN IN PK BD LK NP BT MV AF RU UA BY MD GE AM AZ KZ UZ TM KG TJ MN KP ZA LS " . $africa ),
	);
}

/**
 * The region keys on file for a country, split by disc format.
 *
 * @param string $country ISO code, country name, or empty.
 * @return array dvd => keys, bd => keys; both empty when the country is unknown.
 */
function abh_disc_country_regions( $country ) {
	static $map = null;
	if ( $map === null ) {
		$map = array();
		foreach ( abh_disc_region_groups() as $group ) {
			foreach ( preg_split( "/\s+/", trim( $group["countries"] ) ) as $code ) {
				if ( $code === "" ) {
					continue;
				}
				if ( ! isset( $map[ $code ][ $group["kind"] ] ) ) {
					$map[ $code ][ $group["kind"] ] = array();
				}
				$map[ $code ][ $group["kind"] ][] = $group["region"];
			}
		}
	}
	$country = abh_disc_match_country( $country );
	return isset( $map[ $country ] ) ? $map[ $country ] : array();
}

/**
 * Which zone kind a region key is, if it is a zone at all.
 *
 * Region free, A+B+C, NTSC, and PAL are not zones a country can contradict, so
 * they answer empty and fit everywhere.
 *
 * @param string $region
 * @return string dvd|bd|""
 */
function abh_disc_region_kind( $region ) {
	$region = abh_disc_match_region( $region );
	if ( in_array( $region, array( "", "free", "dvd-0", "bd-abc", "ntsc", "pal" ), true ) ) {
		return "";
	}
	if ( strpos( $region, "dvd-" ) === 0 ) {
		return "dvd";
	}
	if ( strpos( $region, "bd-" ) === 0 ) {
		return "bd";
	}
	return "";
}

/**
 * Whether a region can belong to a country.
 *
 * True when either side is unknown. The rule is here to catch a contradiction,
 * not to demand a zone list, so a disc we cannot place is never refused.
 *
 * @param string $region  As stored, or as a provider wrote it.
 * @param string $country ISO code, country name, or empty.
 * @return bool
 */
function abh_disc_region_fits_country( $region, $country ) {
	$kind = abh_disc_region_kind( $region );
	if ( $kind === "" ) {
		return true;
	}
	$country = abh_disc_match_country( $country );
	if ( $country === "" ) {
		return true;
	}
	$known = abh_disc_country_regions( $country );
	if ( empty( $known[ $kind ] ) ) {
		return true;
	}
	return in_array( abh_disc_match_region( $region ), $known[ $kind ], true );
}

/**
 * Whether a region can belong to a format.
 *
 * A DVD region code on a Blu-ray, or a Blu-ray zone on a tape, is a
 * contradiction rather than a second fact. UHD shares Blu-ray's zones.
 *
 * @param string $region
 * @param string $format
 * @return bool
 */
function abh_disc_region_fits_format( $region, $format ) {
	$region = abh_disc_match_region( $region );
	$format = sanitize_key( $format );
	if ( $region === "" || $format === "" ) {
		return true;
	}
	if ( $region === "ntsc" || $region === "pal" ) {
		// A video system, so tape and the DVD era, never a Blu-ray.
		return in_array( $format, array( "dvd", "vhs", "betamax", "laserdisc", "other" ), true );
	}
	$kind = abh_disc_region_kind( $region );
	if ( $kind === "dvd" ) {
		return $format === "dvd";
	}
	if ( $kind === "bd" ) {
		return in_array( $format, array( "blu-ray", "uhd" ), true );
	}
	return true;
}

function abh_disc_region_label( $stored ) {
	$key = abh_disc_match_region( $stored );
	if ( $key === "" ) {
		return "";
	}
	$regions = abh_disc_regions();
	return $regions[ $key ];
}

function abh_disc_region_code( $stored ) {
	$key = abh_disc_match_region( $stored );
	$map = array(
		"free"   => "free",
		"dvd-0"  => "0",
		"dvd-1"  => "1",
		"dvd-2"  => "2",
		"dvd-3"  => "3",
		"dvd-4"  => "4",
		"dvd-5"  => "5",
		"dvd-6"  => "6",
		"bd-a"   => "A",
		"bd-b"   => "B",
		"bd-c"   => "C",
		"bd-abc" => "ABC",
		"ntsc"   => "NTSC",
		"pal"    => "PAL",
	);
	return isset( $map[ $key ] ) ? $map[ $key ] : "";
}
