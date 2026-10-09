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
