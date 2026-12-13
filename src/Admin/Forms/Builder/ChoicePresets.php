<?php
/**
 * Supply insertion-only choice catalogues without linking saved fields to presets.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Admin\Forms\Builder;

use LogicalForms\Fields\Choices;
use LogicalForms\Settings\Schema;
use LogicalForms\Data\Countries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bundle CLDR 48 labels and native calendar names for the existing choice editor.
 *
 * Country and language data use Unicode License V3; see licenses/choice-presets.md.
 */
final class ChoicePresets {

	/**
	 * Project validated editor-only insertion lists after extension filtering.
	 *
	 * @param array $context Form identity and editor surface.
	 *
	 * @return array Catalog with explicit label/value rows.
	 */
	public static function catalog( array $context = [] ): array {
		try {
			$presets = apply_filters( 'logical_forms_choice_presets', self::all(), $context );
		} catch ( \Throwable $error ) {
			return [];
		}

		if ( ! is_array( $presets ) ) {
			return [];
		}

		$result = [];

		foreach ( $presets as $key => $preset ) {
			if ( ! Schema::valid_key( $key ) || ! is_array( $preset ) || ! is_string( $preset['label'] ?? null ) || '' === trim( $preset['label'] ) || ! is_array( $preset['choices'] ?? null ) ) {
				continue;
			}

			$choices = [];

			foreach ( $preset['choices'] as $value => $label ) {
				$choices[] = [
					'label' => $label,
					'value' => (string) $value,
				];
			}

			if ( Choices::valid( $choices ) ) {
				$result[ $key ] = [
					'label'   => sanitize_text_field( $preset['label'] ),
					'choices' => $choices,
				];
			}
		}

		return $result;
	}

	/**
	 * Return the available catalogues in their editor order.
	 *
	 * @return array Named presets with editable labels and stable saved values.
	 */
	public static function all(): array {
		global $wp_locale;

		$days       = [];
		$day_values = [
			'monday',
			'tuesday',
			'wednesday',
			'thursday',
			'friday',
			'saturday',
			'sunday',
		];

		foreach ( $day_values as $index => $value ) {
			$days[ $value ] = $wp_locale->get_weekday( ( $index + 1 ) % 7 );
		}

		$months       = [];
		$month_values = [
			'january',
			'february',
			'march',
			'april',
			'may',
			'june',
			'july',
			'august',
			'september',
			'october',
			'november',
			'december',
		];

		foreach ( $month_values as $index => $value ) {
			$months[ $value ] = $wp_locale->get_month( $index + 1 );
		}

		return [
			'languages' => [
				'label'   => __( 'Languages', 'logical-forms' ),
				'choices' => self::languages(),
			],
			'countries' => [
				'label'   => __( 'Countries and territories', 'logical-forms' ),
				'choices' => Countries::all(),
			],
			'us_states' => [
				'label'   => __( 'US states and Washington, DC', 'logical-forms' ),
				'choices' => self::us_states(),
			],
			'days'      => [
				'label'   => __( 'Days of the week', 'logical-forms' ),
				'choices' => $days,
			],
			'months'    => [
				'label'   => __( 'Months', 'logical-forms' ),
				'choices' => $months,
			],
		];
	}

	/**
	 * Return bundled language labels; saved codes never depend on translations.
	 *
	 * @return array<string, string> CLDR 48 labels keyed by stable lowercase codes.
	 */
	private static function languages(): array {
		return [
			'ab'  => __( 'Abkhazian', 'logical-forms' ),
			'aa'  => __( 'Afar', 'logical-forms' ),
			'af'  => __( 'Afrikaans', 'logical-forms' ),
			'ak'  => __( 'Akan', 'logical-forms' ),
			'sq'  => __( 'Albanian', 'logical-forms' ),
			'am'  => __( 'Amharic', 'logical-forms' ),
			'ar'  => __( 'Arabic', 'logical-forms' ),
			'an'  => __( 'Aragonese', 'logical-forms' ),
			'hy'  => __( 'Armenian', 'logical-forms' ),
			'as'  => __( 'Assamese', 'logical-forms' ),
			'av'  => __( 'Avaric', 'logical-forms' ),
			'ae'  => __( 'Avestan', 'logical-forms' ),
			'ay'  => __( 'Aymara', 'logical-forms' ),
			'az'  => __( 'Azerbaijani', 'logical-forms' ),
			'bm'  => __( 'Bambara', 'logical-forms' ),
			'bn'  => __( 'Bangla', 'logical-forms' ),
			'ba'  => __( 'Bashkir', 'logical-forms' ),
			'eu'  => __( 'Basque', 'logical-forms' ),
			'be'  => __( 'Belarusian', 'logical-forms' ),
			'bi'  => __( 'Bislama', 'logical-forms' ),
			'bs'  => __( 'Bosnian', 'logical-forms' ),
			'br'  => __( 'Breton', 'logical-forms' ),
			'bg'  => __( 'Bulgarian', 'logical-forms' ),
			'my'  => __( 'Burmese', 'logical-forms' ),
			'yue' => __( 'Cantonese', 'logical-forms' ),
			'ca'  => __( 'Catalan', 'logical-forms' ),
			'ceb' => __( 'Cebuano', 'logical-forms' ),
			'ch'  => __( 'Chamorro', 'logical-forms' ),
			'ce'  => __( 'Chechen', 'logical-forms' ),
			'zh'  => __( 'Chinese', 'logical-forms' ),
			'cu'  => __( 'Church Slavic', 'logical-forms' ),
			'cv'  => __( 'Chuvash', 'logical-forms' ),
			'kw'  => __( 'Cornish', 'logical-forms' ),
			'co'  => __( 'Corsican', 'logical-forms' ),
			'cr'  => __( 'Cree', 'logical-forms' ),
			'hr'  => __( 'Croatian', 'logical-forms' ),
			'cs'  => __( 'Czech', 'logical-forms' ),
			'da'  => __( 'Danish', 'logical-forms' ),
			'dv'  => __( 'Divehi', 'logical-forms' ),
			'nl'  => __( 'Dutch', 'logical-forms' ),
			'dz'  => __( 'Dzongkha', 'logical-forms' ),
			'en'  => __( 'English', 'logical-forms' ),
			'eo'  => __( 'Esperanto', 'logical-forms' ),
			'et'  => __( 'Estonian', 'logical-forms' ),
			'ee'  => __( 'Ewe', 'logical-forms' ),
			'fo'  => __( 'Faroese', 'logical-forms' ),
			'fj'  => __( 'Fijian', 'logical-forms' ),
			'fil' => __( 'Filipino', 'logical-forms' ),
			'fi'  => __( 'Finnish', 'logical-forms' ),
			'fr'  => __( 'French', 'logical-forms' ),
			'ff'  => __( 'Fula', 'logical-forms' ),
			'gl'  => __( 'Galician', 'logical-forms' ),
			'lg'  => __( 'Ganda', 'logical-forms' ),
			'ka'  => __( 'Georgian', 'logical-forms' ),
			'de'  => __( 'German', 'logical-forms' ),
			'el'  => __( 'Greek', 'logical-forms' ),
			'gn'  => __( 'Guarani', 'logical-forms' ),
			'gu'  => __( 'Gujarati', 'logical-forms' ),
			'ht'  => __( 'Haitian Creole', 'logical-forms' ),
			'ha'  => __( 'Hausa', 'logical-forms' ),
			'haw' => __( 'Hawaiian', 'logical-forms' ),
			'he'  => __( 'Hebrew', 'logical-forms' ),
			'hz'  => __( 'Herero', 'logical-forms' ),
			'hi'  => __( 'Hindi', 'logical-forms' ),
			'ho'  => __( 'Hiri Motu', 'logical-forms' ),
			'hu'  => __( 'Hungarian', 'logical-forms' ),
			'is'  => __( 'Icelandic', 'logical-forms' ),
			'io'  => __( 'Ido', 'logical-forms' ),
			'ig'  => __( 'Igbo', 'logical-forms' ),
			'id'  => __( 'Indonesian', 'logical-forms' ),
			'ia'  => __( 'Interlingua', 'logical-forms' ),
			'ie'  => __( 'Interlingue', 'logical-forms' ),
			'iu'  => __( 'Inuktitut', 'logical-forms' ),
			'ik'  => __( 'Inupiaq', 'logical-forms' ),
			'ga'  => __( 'Irish', 'logical-forms' ),
			'it'  => __( 'Italian', 'logical-forms' ),
			'ja'  => __( 'Japanese', 'logical-forms' ),
			'jv'  => __( 'Javanese', 'logical-forms' ),
			'kl'  => __( 'Kalaallisut', 'logical-forms' ),
			'kn'  => __( 'Kannada', 'logical-forms' ),
			'kr'  => __( 'Kanuri', 'logical-forms' ),
			'ks'  => __( 'Kashmiri', 'logical-forms' ),
			'kk'  => __( 'Kazakh', 'logical-forms' ),
			'km'  => __( 'Khmer', 'logical-forms' ),
			'ki'  => __( 'Kikuyu', 'logical-forms' ),
			'rw'  => __( 'Kinyarwanda', 'logical-forms' ),
			'kv'  => __( 'Komi', 'logical-forms' ),
			'kg'  => __( 'Kongo', 'logical-forms' ),
			'ko'  => __( 'Korean', 'logical-forms' ),
			'kj'  => __( 'Kuanyama', 'logical-forms' ),
			'ku'  => __( 'Kurdish', 'logical-forms' ),
			'ky'  => __( 'Kyrgyz', 'logical-forms' ),
			'lo'  => __( 'Lao', 'logical-forms' ),
			'la'  => __( 'Latin', 'logical-forms' ),
			'lv'  => __( 'Latvian', 'logical-forms' ),
			'li'  => __( 'Limburgish', 'logical-forms' ),
			'ln'  => __( 'Lingala', 'logical-forms' ),
			'lt'  => __( 'Lithuanian', 'logical-forms' ),
			'lu'  => __( 'Luba-Katanga', 'logical-forms' ),
			'lb'  => __( 'Luxembourgish', 'logical-forms' ),
			'mk'  => __( 'Macedonian', 'logical-forms' ),
			'mg'  => __( 'Malagasy', 'logical-forms' ),
			'ms'  => __( 'Malay', 'logical-forms' ),
			'ml'  => __( 'Malayalam', 'logical-forms' ),
			'mt'  => __( 'Maltese', 'logical-forms' ),
			'gv'  => __( 'Manx', 'logical-forms' ),
			'mr'  => __( 'Marathi', 'logical-forms' ),
			'mh'  => __( 'Marshallese', 'logical-forms' ),
			'mn'  => __( 'Mongolian', 'logical-forms' ),
			'mi'  => __( 'Māori', 'logical-forms' ),
			'na'  => __( 'Nauru', 'logical-forms' ),
			'nv'  => __( 'Navajo', 'logical-forms' ),
			'ng'  => __( 'Ndonga', 'logical-forms' ),
			'ne'  => __( 'Nepali', 'logical-forms' ),
			'nd'  => __( 'North Ndebele', 'logical-forms' ),
			'se'  => __( 'Northern Sami', 'logical-forms' ),
			'no'  => __( 'Norwegian', 'logical-forms' ),
			'nb'  => __( 'Norwegian Bokmål', 'logical-forms' ),
			'nn'  => __( 'Norwegian Nynorsk', 'logical-forms' ),
			'ny'  => __( 'Nyanja', 'logical-forms' ),
			'oc'  => __( 'Occitan', 'logical-forms' ),
			'or'  => __( 'Odia', 'logical-forms' ),
			'oj'  => __( 'Ojibwa', 'logical-forms' ),
			'om'  => __( 'Oromo', 'logical-forms' ),
			'os'  => __( 'Ossetic', 'logical-forms' ),
			'pi'  => __( 'Pali', 'logical-forms' ),
			'ps'  => __( 'Pashto', 'logical-forms' ),
			'fa'  => __( 'Persian', 'logical-forms' ),
			'pl'  => __( 'Polish', 'logical-forms' ),
			'pt'  => __( 'Portuguese', 'logical-forms' ),
			'pa'  => __( 'Punjabi', 'logical-forms' ),
			'qu'  => __( 'Quechua', 'logical-forms' ),
			'ro'  => __( 'Romanian', 'logical-forms' ),
			'rm'  => __( 'Romansh', 'logical-forms' ),
			'rn'  => __( 'Rundi', 'logical-forms' ),
			'ru'  => __( 'Russian', 'logical-forms' ),
			'sm'  => __( 'Samoan', 'logical-forms' ),
			'sg'  => __( 'Sango', 'logical-forms' ),
			'sa'  => __( 'Sanskrit', 'logical-forms' ),
			'sc'  => __( 'Sardinian', 'logical-forms' ),
			'gd'  => __( 'Scottish Gaelic', 'logical-forms' ),
			'sr'  => __( 'Serbian', 'logical-forms' ),
			'sn'  => __( 'Shona', 'logical-forms' ),
			'ii'  => __( 'Sichuan Yi', 'logical-forms' ),
			'sd'  => __( 'Sindhi', 'logical-forms' ),
			'si'  => __( 'Sinhala', 'logical-forms' ),
			'sk'  => __( 'Slovak', 'logical-forms' ),
			'sl'  => __( 'Slovenian', 'logical-forms' ),
			'so'  => __( 'Somali', 'logical-forms' ),
			'nr'  => __( 'South Ndebele', 'logical-forms' ),
			'st'  => __( 'Southern Sotho', 'logical-forms' ),
			'es'  => __( 'Spanish', 'logical-forms' ),
			'su'  => __( 'Sundanese', 'logical-forms' ),
			'sw'  => __( 'Swahili', 'logical-forms' ),
			'ss'  => __( 'Swati', 'logical-forms' ),
			'sv'  => __( 'Swedish', 'logical-forms' ),
			'ty'  => __( 'Tahitian', 'logical-forms' ),
			'tg'  => __( 'Tajik', 'logical-forms' ),
			'ta'  => __( 'Tamil', 'logical-forms' ),
			'tt'  => __( 'Tatar', 'logical-forms' ),
			'te'  => __( 'Telugu', 'logical-forms' ),
			'th'  => __( 'Thai', 'logical-forms' ),
			'bo'  => __( 'Tibetan', 'logical-forms' ),
			'ti'  => __( 'Tigrinya', 'logical-forms' ),
			'to'  => __( 'Tongan', 'logical-forms' ),
			'ts'  => __( 'Tsonga', 'logical-forms' ),
			'tn'  => __( 'Tswana', 'logical-forms' ),
			'tr'  => __( 'Turkish', 'logical-forms' ),
			'tk'  => __( 'Turkmen', 'logical-forms' ),
			'uk'  => __( 'Ukrainian', 'logical-forms' ),
			'ur'  => __( 'Urdu', 'logical-forms' ),
			'ug'  => __( 'Uyghur', 'logical-forms' ),
			'uz'  => __( 'Uzbek', 'logical-forms' ),
			've'  => __( 'Venda', 'logical-forms' ),
			'vi'  => __( 'Vietnamese', 'logical-forms' ),
			'vo'  => __( 'Volapük', 'logical-forms' ),
			'wa'  => __( 'Walloon', 'logical-forms' ),
			'cy'  => __( 'Welsh', 'logical-forms' ),
			'fy'  => __( 'Western Frisian', 'logical-forms' ),
			'wo'  => __( 'Wolof', 'logical-forms' ),
			'xh'  => __( 'Xhosa', 'logical-forms' ),
			'yi'  => __( 'Yiddish', 'logical-forms' ),
			'yo'  => __( 'Yoruba', 'logical-forms' ),
			'za'  => __( 'Zhuang', 'logical-forms' ),
			'zu'  => __( 'Zulu', 'logical-forms' ),
		];
	}

	/**
	 * Return the 50 US states and Washington, DC using prefixed postal codes.
	 *
	 * @return array<string, string> Standalone choices, not dependent country fields.
	 */
	private static function us_states(): array {
		return [
			'us_al' => __( 'Alabama', 'logical-forms' ),
			'us_ak' => __( 'Alaska', 'logical-forms' ),
			'us_az' => __( 'Arizona', 'logical-forms' ),
			'us_ar' => __( 'Arkansas', 'logical-forms' ),
			'us_ca' => __( 'California', 'logical-forms' ),
			'us_co' => __( 'Colorado', 'logical-forms' ),
			'us_ct' => __( 'Connecticut', 'logical-forms' ),
			'us_de' => __( 'Delaware', 'logical-forms' ),
			'us_fl' => __( 'Florida', 'logical-forms' ),
			'us_ga' => __( 'Georgia', 'logical-forms' ),
			'us_hi' => __( 'Hawaii', 'logical-forms' ),
			'us_id' => __( 'Idaho', 'logical-forms' ),
			'us_il' => __( 'Illinois', 'logical-forms' ),
			'us_in' => __( 'Indiana', 'logical-forms' ),
			'us_ia' => __( 'Iowa', 'logical-forms' ),
			'us_ks' => __( 'Kansas', 'logical-forms' ),
			'us_ky' => __( 'Kentucky', 'logical-forms' ),
			'us_la' => __( 'Louisiana', 'logical-forms' ),
			'us_me' => __( 'Maine', 'logical-forms' ),
			'us_md' => __( 'Maryland', 'logical-forms' ),
			'us_ma' => __( 'Massachusetts', 'logical-forms' ),
			'us_mi' => __( 'Michigan', 'logical-forms' ),
			'us_mn' => __( 'Minnesota', 'logical-forms' ),
			'us_ms' => __( 'Mississippi', 'logical-forms' ),
			'us_mo' => __( 'Missouri', 'logical-forms' ),
			'us_mt' => __( 'Montana', 'logical-forms' ),
			'us_ne' => __( 'Nebraska', 'logical-forms' ),
			'us_nv' => __( 'Nevada', 'logical-forms' ),
			'us_nh' => __( 'New Hampshire', 'logical-forms' ),
			'us_nj' => __( 'New Jersey', 'logical-forms' ),
			'us_nm' => __( 'New Mexico', 'logical-forms' ),
			'us_ny' => __( 'New York', 'logical-forms' ),
			'us_nc' => __( 'North Carolina', 'logical-forms' ),
			'us_nd' => __( 'North Dakota', 'logical-forms' ),
			'us_oh' => __( 'Ohio', 'logical-forms' ),
			'us_ok' => __( 'Oklahoma', 'logical-forms' ),
			'us_or' => __( 'Oregon', 'logical-forms' ),
			'us_pa' => __( 'Pennsylvania', 'logical-forms' ),
			'us_ri' => __( 'Rhode Island', 'logical-forms' ),
			'us_sc' => __( 'South Carolina', 'logical-forms' ),
			'us_sd' => __( 'South Dakota', 'logical-forms' ),
			'us_tn' => __( 'Tennessee', 'logical-forms' ),
			'us_tx' => __( 'Texas', 'logical-forms' ),
			'us_ut' => __( 'Utah', 'logical-forms' ),
			'us_vt' => __( 'Vermont', 'logical-forms' ),
			'us_va' => __( 'Virginia', 'logical-forms' ),
			'us_wa' => __( 'Washington', 'logical-forms' ),
			'us_dc' => __( 'Washington, DC', 'logical-forms' ),
			'us_wv' => __( 'West Virginia', 'logical-forms' ),
			'us_wi' => __( 'Wisconsin', 'logical-forms' ),
			'us_wy' => __( 'Wyoming', 'logical-forms' ),
		];
	}
}
