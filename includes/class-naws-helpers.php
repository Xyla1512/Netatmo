<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Returns the wp_kses() allowlist for SVG output.
 * Use with: echo wp_kses( $svg, naws_svg_kses_args() );
 *
 * @return array<string, array<string, bool>>
 */
function naws_svg_kses_args(): array {
    static $allowed = null;
    if ( null === $allowed ) {
        $allowed = [
            // Keys in lower case: wp_kses_attr_check() lowercases attribute names
            // before the lookup, so 'viewBox' never matched and was stripped.
            'svg'      => [ 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true,
                            'fill' => true, 'stroke' => true, 'stroke-width' => true,
                            'stroke-linecap' => true, 'stroke-linejoin' => true,
                            'class' => true, 'aria-hidden' => true, 'focusable' => true ],
            'rect'     => [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true,
                            'fill' => true, 'stroke' => true, 'stroke-width' => true,
                            'stroke-linecap' => true, 'stroke-linejoin' => true ],
            'text'     => [ 'x' => true, 'y' => true, 'text-anchor' => true, 'font-family' => true,
                            'font-size' => true, 'font-weight' => true, 'fill' => true, 'stroke' => true ],
            'path'     => [ 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true,
                            'stroke-linecap' => true, 'stroke-linejoin' => true, 'opacity' => true ],
            'circle'   => [ 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true,
                            'stroke' => true, 'stroke-width' => true, 'opacity' => true,
                            'stroke-linecap' => true, 'stroke-linejoin' => true ],
            'line'     => [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true,
                            'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true ],
            'polyline' => [ 'points' => true, 'fill' => true, 'stroke' => true,
                            'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true ],
            'polygon'  => [ 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ],
            'g'        => [ 'fill' => true, 'stroke' => true, 'stroke-width' => true,
                            'stroke-linecap' => true, 'stroke-linejoin' => true, 'opacity' => true ],
        ];
    }
    return $allowed;
}

/**
 * Sanitize SVG markup using wp_kses() with a strict allowlist.
 *
 * @param  string $svg  Raw SVG markup.
 * @return string       Sanitized SVG markup safe for output via wp_kses().
 */
function naws_kses_svg( string $svg ): string {
    return wp_kses( $svg, naws_svg_kses_args() );
}

/**
 * The timezone all local day boundaries and hour-of-day checks are based on.
 *
 * This is the site timezone, matching what wp_date() already formats with.
 * Everything in this plugin that turns a calendar date into a timestamp — daily
 * summaries, the importer, night mode — has to agree on one zone, or the day
 * boundaries drift apart between components.
 *
 * @return DateTimeZone
 */
function naws_timezone(): DateTimeZone {
    return wp_timezone();
}

class NAWS_Helpers {

    /**
     * Cache-busting version for an asset: its modification time, falling
     * back to the plugin version.
     *
     * NAWS_VERSION alone is not enough between releases. A stylesheet that
     * changes while the version number stays put keeps its URL, so the
     * browser serves the copy it already has — the change is on the server
     * and nowhere to be seen. Every release ships new files with new
     * timestamps, so this is at least as fresh as the version was.
     *
     * @param string $rel Path relative to the plugin directory.
     * @return string
     */
    public static function asset_version( string $rel ): string {
        $path = NAWS_PLUGIN_DIR . $rel;
        $time = file_exists( $path ) ? filemtime( $path ) : false;

        return $time ? NAWS_VERSION . '.' . $time : NAWS_VERSION;
    }

    public static function get_label( $parameter ) {
        $labels = [
            'Temperature'       => __( 'Temperature', 'xtx-integration-for-netatmo' ),
            'CO2'               => __( 'CO₂ Concentration', 'xtx-integration-for-netatmo' ),
            'Humidity'          => _x( 'Humidity', 'param_humidity', 'xtx-integration-for-netatmo' ),
            'Noise'             => __( 'Noise Level', 'xtx-integration-for-netatmo' ),
            'Pressure'          => __( 'Pressure (relative)', 'xtx-integration-for-netatmo' ),
            'AbsolutePressure'  => __( 'Pressure (absolute)', 'xtx-integration-for-netatmo' ),
            'Rain'              => __( 'Precipitation', 'xtx-integration-for-netatmo' ),
            'sum_rain_1'        => __( 'Total last hour', 'xtx-integration-for-netatmo' ),
            'sum_rain_24'       => __( 'Total last 24h', 'xtx-integration-for-netatmo' ),
            'WindStrength'      => __( 'Wind Speed', 'xtx-integration-for-netatmo' ),
            'WindAngle'         => __( 'Wind Direction (compass)', 'xtx-integration-for-netatmo' ),
            'GustStrength'      => __( 'Gust Speed', 'xtx-integration-for-netatmo' ),
            'GustAngle'         => __( 'Gust Direction', 'xtx-integration-for-netatmo' ),
            'min_temp'          => __( 'Min Temperature (day)', 'xtx-integration-for-netatmo' ),
            'max_temp'          => __( 'Max Temperature (day)', 'xtx-integration-for-netatmo' ),
            'date_min_temp'     => __( 'Min Temperature (day)', 'xtx-integration-for-netatmo' ),
            'date_max_temp'     => __( 'Max Temperature (day)', 'xtx-integration-for-netatmo' ),
            'health_idx'        => 'Health Index',
        ];
        return $labels[ $parameter ] ?? ucfirst( str_replace( '_', ' ', $parameter ) );
    }

    public static function get_icon( $parameter ) {
        // Map parameter names to icon set keys
        $param_to_key = [
            'Temperature'      => 'temp',
            'CO2'              => 'co2',
            'Humidity'         => 'humid',
            'Noise'            => 'noise',
            'Pressure'         => 'press',
            'AbsolutePressure' => 'press',
            'Rain'             => 'rain',
            'sum_rain_1'       => 'rain',
            'sum_rain_24'      => 'rain',
            'WindStrength'     => 'wind',
            'WindAngle'        => 'wind',
            'GustStrength'     => 'wind',
            'GustAngle'        => 'wind',
            'health_idx'       => 'temp',
        ];

        if ( class_exists( 'NAWS_Icons' ) ) {
            $key = $param_to_key[ $parameter ] ?? null;
            if ( $key ) {
                $icons = NAWS_Icons::get_set();
                return $icons[ $key ] ?? '';
            }
        }

        // Without the icon class (or for a reading it does not know) no symbol:
        // an emoji here would let WordPress fetch an image from s.w.org.
        return '';
    }

    public static function get_css_class( $parameter ) {
        $classes = [
            'Temperature'      => 'naws-temp',
            'CO2'              => 'naws-co2',
            'Humidity'         => 'naws-humidity',
            'Noise'            => 'naws-noise',
            'Pressure'         => 'naws-pressure',
            'AbsolutePressure' => 'naws-pressure',
            'Rain'             => 'naws-rain',
            'sum_rain_1'       => 'naws-rain',
            'sum_rain_24'      => 'naws-rain',
            'WindStrength'     => 'naws-wind',
            'GustStrength'     => 'naws-wind',
            'health_idx'       => 'naws-health',
        ];
        return $classes[ $parameter ] ?? 'naws-other';
    }

    /**
     * Puts a list of ids into a saved order.
     *
     * The order comes from an option the user arranged by hand; the ids come
     * from what actually exists right now. The two drift apart on their own:
     * an indoor module gets renamed or removed and takes its ids with it, a
     * new one appears, an update adds a card that was not there at the last
     * save. So the order decides position only — never membership. Ids the
     * order does not mention keep their original relative order at the end,
     * which is what makes a new module show up instead of quietly vanishing.
     *
     * @param array<int,string> $ids   Ids that exist, in their default order.
     * @param array<int,string> $order Saved order; unknown entries ignored.
     * @return array<int,string> Every id from $ids exactly once.
     */
    public static function apply_order( array $ids, array $order ): array {
        $sorted = [];
        foreach ( $order as $id ) {
            if ( in_array( $id, $ids, true ) && ! in_array( $id, $sorted, true ) ) {
                $sorted[] = $id;
            }
        }
        foreach ( $ids as $id ) {
            if ( ! in_array( $id, $sorted, true ) ) {
                $sorted[] = $id;
            }
        }
        return $sorted;
    }

    /**
     * Cleans a submitted sort order before it is stored.
     *
     * Deliberately not sanitize_key(): that lowercases, and half of these ids
     * are Netatmo parameter names — Temperature, WindStrength, CO2. Folded to
     * lowercase they would never match a card again, and sorting would
     * silently stop working. Letters, digits, underscore and hyphen are
     * exactly what an id is made of, so everything else goes.
     *
     * @param array<mixed> $order Raw ids as submitted.
     * @return array<int,string>
     */
    public static function sanitize_order( array $order ): array {
        $clean = [];

        foreach ( $order as $id ) {
            if ( ! is_scalar( $id ) ) {
                continue;
            }
            $id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id );
            if ( $id !== '' ) {
                $clean[] = $id;
            }
        }

        return $clean;
    }

    /**
     * Reorders a list of definitions by the order stored in an option.
     *
     * @param array<int,array<string,mixed>> $defs   Definitions with an id key.
     * @param string                         $option Option holding the order.
     * @return array<int,array<string,mixed>>
     */
    private static function ordered_by_option( array $defs, string $option ): array {
        $by_id = array_column( $defs, null, 'id' );
        $order = self::apply_order( array_keys( $by_id ), (array) get_option( $option, [] ) );

        return array_values( array_map(
            static function ( $id ) use ( $by_id ) { return $by_id[ $id ]; },
            $order
        ) );
    }

    /**
     * Every yearly-comparison chart, in the order the front end draws it.
     *
     * Five fixed charts for the station itself, then two per indoor module.
     * The history template and the settings screen read this one list, so
     * the switches there and the charts here can never disagree about which
     * charts exist or what they are called.
     *
     * @return array<int,array<string,string>> id, label, icon.
     */
    public static function history_chart_defs(): array {
        $defs = [
            [ 'id' => 'temp_minmax', 'label' => __( 'Temperature Min / Max', 'xtx-integration-for-netatmo' ) ],
            [ 'id' => 'temp_avg',    'label' => __( 'Annual Average Temperature', 'xtx-integration-for-netatmo' ) ],
            [ 'id' => 'pressure',    'label' => __( 'Pressure (Annual Mean)', 'xtx-integration-for-netatmo' ) ],
            [ 'id' => 'rain',        'label' => __( 'Annual Precipitation', 'xtx-integration-for-netatmo' ) ],
            [ 'id' => 'humidity',    'label' => __( 'Outdoor Humidity (Annual Mean)', 'xtx-integration-for-netatmo' ) ],
        ];

        foreach ( self::indoor_chart_defs() as $indoor ) {
            $defs[] = [
                'id'    => $indoor['id'],
                'label' => $indoor['label'],
            ];
        }

        return self::ordered_by_option( $defs, 'naws_history_chart_order' );
    }

    /**
     * Which readings belong to which module.
     *
     * Switching a module off hides everything it measures, so this is what
     * the master toggle expands to. The live template used to carry its own
     * copy of this list, and that copy was missing Humidity_indoor: turning
     * the base station off hid all of its readings except that one, which
     * stayed on the dashboard with nothing around it.
     *
     * Not every entry is a card — AbsolutePressure and the gust readings
     * feed cards rather than being one. They belong here anyway: this maps
     * readings, and hiding a module has to hide the readings a card falls
     * back to as well.
     *
     * @return array<string,array<int,string>> module type => parameter keys.
     */
    public static function module_param_map(): array {
        $map = [
            'NAMain'    => [ 'Temperature_indoor', 'Humidity_indoor', 'Pressure', 'AbsolutePressure', 'CO2', 'Noise' ],
            'NAModule1' => [ 'Temperature', 'min_temp', 'max_temp', 'Humidity' ],
            'NAModule2' => [ 'WindStrength', 'GustStrength', 'WindAngle', 'GustAngle' ],
            'NAModule3' => [ 'Rain', 'sum_rain_1', 'sum_rain_24' ],
        ];

        foreach ( self::indoor_module_slugs() as $module ) {
            $slug = $module['slug'];
            $map[ 'NAModule4_' . $slug ] = [
                'Temperature_' . $slug,
                'Humidity_' . $slug,
                'CO2_' . $slug,
                'Noise_' . $slug,
            ];
        }

        return $map;
    }

    /**
     * Every 24h chart the live dashboard can draw for this station, in the
     * saved order (default: the order templates/live.php builds them in).
     *
     * Ids are the chart keys of templates/live.php, the same values
     * naws_live_hidden_charts stores; `module` is the value of the module
     * switch on the live settings screen, as in live_card_defs(). Only
     * modules the station has are listed: a chart for a module that does
     * not exist has no place to be sorted to.
     *
     * @return array<int,array<string,string>> id, module, label, group.
     */
    public static function live_chart_defs(): array {
        $outdoor = self::type_display_name( 'NAModule1' ) ?: __( 'Outdoor', 'xtx-integration-for-netatmo' );
        $base    = self::type_display_name( 'NAMain' ) ?: __( 'Base', 'xtx-integration-for-netatmo' );
        $types   = array_column( NAWS_Database::get_modules( true ), 'module_type' );

        $defs = [];
        if ( in_array( 'NAModule1', $types, true ) ) {
            $defs[] = [ 'id' => 'Temperature', 'module' => 'NAModule1', 'label' => __( 'Temperature', 'xtx-integration-for-netatmo' ), 'group' => $outdoor ];
            $defs[] = [ 'id' => 'Humidity',    'module' => 'NAModule1', 'label' => _x( 'Humidity', 'card_humidity', 'xtx-integration-for-netatmo' ), 'group' => $outdoor ];
        }
        if ( in_array( 'NAMain', $types, true ) ) {
            $defs[] = [ 'id' => 'Temperature_indoor', 'module' => 'NAMain', 'label' => __( 'Temperature', 'xtx-integration-for-netatmo' ), 'group' => $base ];
            $defs[] = [ 'id' => 'Humidity_indoor',    'module' => 'NAMain', 'label' => _x( 'Humidity', 'card_humidity', 'xtx-integration-for-netatmo' ), 'group' => $base ];
            $defs[] = [ 'id' => 'Pressure',           'module' => 'NAMain', 'label' => __( 'Air Pressure', 'xtx-integration-for-netatmo' ), 'group' => $base ];
            $defs[] = [ 'id' => 'CO2',                'module' => 'NAMain', 'label' => __( 'CO₂', 'xtx-integration-for-netatmo' ), 'group' => $base ];
            $defs[] = [ 'id' => 'Noise',              'module' => 'NAMain', 'label' => _x( 'Noise', 'card_noise', 'xtx-integration-for-netatmo' ), 'group' => $base ];
        }
        if ( in_array( 'NAModule2', $types, true ) ) {
            $defs[] = [ 'id' => 'WindStrength', 'module' => 'NAModule2', 'label' => __( 'Wind', 'xtx-integration-for-netatmo' ), 'group' => '' ];
            $defs[] = [ 'id' => 'GustStrength', 'module' => 'NAModule2', 'label' => __( 'Gusts', 'xtx-integration-for-netatmo' ), 'group' => '' ];
        }
        if ( in_array( 'NAModule3', $types, true ) ) {
            $defs[] = [ 'id' => 'Rain', 'module' => 'NAModule3', 'label' => __( 'Rain (hourly)', 'xtx-integration-for-netatmo' ), 'group' => '' ];
        }
        foreach ( self::indoor_module_slugs() as $module ) {
            [ 'slug' => $slug, 'name' => $name ] = $module;
            foreach ( [ [ 'Temperature_', 'card_temperature' ], [ 'Humidity_', 'card_humidity' ], [ 'CO2_', 'card_co2' ] ] as [ $prefix, $lang_key ] ) {
                $defs[] = [ 'id' => $prefix . $slug, 'module' => 'NAModule4_' . $slug, 'label' => naws_label( $lang_key ), 'group' => $name ];
            }
        }
        foreach ( $defs as &$def ) {
            $def['label'] = html_entity_decode( $def['label'], ENT_QUOTES, 'UTF-8' );
        }
        unset( $def );

        return self::ordered_by_option( $defs, 'naws_live_chart_order' );
    }

    /**
     * Whether a chart's row is hidden in the sorting list: the dashboard
     * draws a chart only when its module is on, its card's parameter is
     * visible and the chart itself is switched on. The live settings
     * script applies the same rule without a reload.
     */
    public static function live_chart_row_hidden( string $id, string $module, array $hidden_params, array $hidden_modules, array $hidden_charts ): bool {
        return in_array( $id, $hidden_charts, true )
            || in_array( $id, $hidden_params, true )
            || in_array( $module, $hidden_modules, true );
    }

    /**
     * Chart keys in the saved order of naws_live_chart_order; keys the
     * order does not know keep their default order at the end.
     *
     * @param array<int,string> $keys Chart keys in their default order.
     * @return array<int,string>
     */
    public static function live_chart_order( array $keys ): array {
        $order = get_option( 'naws_live_chart_order', [] );
        return self::apply_order( $keys, is_array( $order ) ? $order : [] );
    }

    /**
     * Every card the live dashboard draws, in the order it draws them.
     *
     * A card is not the same thing as a reading. The absolute pressure only
     * stands in when the relative one is missing, the gust lives inside the
     * wind gauge, and the rain sums are sub-rows of the rain card — none of
     * them is a box of its own, so none of them can be dragged. Listing them
     * would offer the user positions that do not exist on the page.
     *
     * Label and group stay apart: the label is what the card is called in
     * the front end, the group says where it comes from. Temperature exists
     * outdoors, in the base station and in every indoor module, and the
     * sorting list has to tell those three apart.
     *
     * `stands_in_for` names a card this one only appears in place of. The
     * daily minimum and maximum are sub-rows of the temperature card and move
     * with it; buildLive() promotes them to cards of their own only when the
     * temperature card is switched off. Listing them alongside it would offer
     * two positions for one box.
     *
     * @return array<int,array<string,string>> id, stands_in_for, module,
     *         label, group.
     */
    public static function live_card_defs(): array {
        // The owner's display name replaces the fixed badge, as on the cards.
        $outdoor = self::type_display_name( 'NAModule1' ) ?: __( 'Outdoor', 'xtx-integration-for-netatmo' );
        $base    = self::type_display_name( 'NAMain' ) ?: __( 'Base', 'xtx-integration-for-netatmo' );

        $defs = [
            [ 'id' => 'Temperature',        'stands_in_for' => '', 'module' => 'NAModule1', 'label' => __( 'Temperature', 'xtx-integration-for-netatmo' ), 'group' => $outdoor ],
            [ 'id' => 'min_temp',           'stands_in_for' => 'Temperature', 'module' => 'NAModule1', 'label' => __( 'Temp. Min', 'xtx-integration-for-netatmo' ),    'group' => $outdoor ],
            [ 'id' => 'max_temp',           'stands_in_for' => 'Temperature', 'module' => 'NAModule1', 'label' => __( 'Temp. Max', 'xtx-integration-for-netatmo' ),    'group' => $outdoor ],
            [ 'id' => 'Humidity',           'stands_in_for' => '', 'module' => 'NAModule1', 'label' => _x( 'Humidity', 'card_humidity', 'xtx-integration-for-netatmo' ),    'group' => $outdoor ],
            [ 'id' => 'Pressure',           'stands_in_for' => '', 'module' => 'NAMain',    'label' => __( 'Air Pressure', 'xtx-integration-for-netatmo' ),    'group' => $base ],
            [ 'id' => 'CO2',                'stands_in_for' => '', 'module' => 'NAMain',    'label' => __( 'CO₂', 'xtx-integration-for-netatmo' ),         'group' => $base ],
            [ 'id' => 'Noise',              'stands_in_for' => '', 'module' => 'NAMain',    'label' => _x( 'Noise', 'card_noise', 'xtx-integration-for-netatmo' ),       'group' => $base ],
            [ 'id' => 'Temperature_indoor', 'stands_in_for' => '', 'module' => 'NAMain',    'label' => __( 'Temperature', 'xtx-integration-for-netatmo' ), 'group' => $base ],
            [ 'id' => 'Humidity_indoor',    'stands_in_for' => '', 'module' => 'NAMain',    'label' => _x( 'Humidity', 'card_humidity', 'xtx-integration-for-netatmo' ),    'group' => $base ],
            [ 'id' => 'Rain',               'stands_in_for' => '', 'module' => 'NAModule3', 'label' => __( 'Precipitation', 'xtx-integration-for-netatmo' ),        'group' => '' ],
            [ 'id' => 'WindStrength',       'stands_in_for' => '', 'module' => 'NAModule2', 'label' => __( 'Wind &amp; Gusts', 'xtx-integration-for-netatmo' ),  'group' => '' ],
            [ 'id' => 'WindAngle',          'stands_in_for' => '', 'module' => 'NAModule2', 'label' => __( 'Wind Direction', 'xtx-integration-for-netatmo' ),    'group' => '' ],
        ];

        // Four cards per indoor module, keyed the way buildLive() keys them.
        foreach ( self::indoor_module_slugs() as $module ) {
            [ 'slug' => $slug, 'name' => $name ] = $module;
            foreach ( [
                [ 'Temperature_', 'card_temperature' ],
                [ 'Humidity_',    'card_humidity' ],
                [ 'CO2_',         'card_co2' ],
                [ 'Noise_',       'card_noise' ],
            ] as [ $prefix, $lang_key ] ) {
                $defs[] = [
                    'id'            => $prefix . $slug,
                    'stands_in_for' => '',
                    'module'        => 'NAModule4_' . $slug,
                    'label'         => naws_label( $lang_key ),
                    'group'         => $name,
                ];
            }
        }

        // The front end puts these labels into markup, so some carry an HTML
        // entity. The settings screen escapes on its own and would show the
        // entity twice over; hand it plain text and let it do that.
        foreach ( $defs as &$def ) {
            $def['label'] = html_entity_decode( $def['label'], ENT_QUOTES, 'UTF-8' );
        }
        unset( $def );

        return self::ordered_by_option( $defs, 'naws_live_card_order' );
    }

    /**
     * The indoor modules, keyed by the slug their ids are built from.
     *
     * The slug turns a module name into something that survives being part
     * of an id and a param key: lowercase, letters and digits only, capped
     * at sixteen characters, falling back to the tail of the MAC when a name
     * has nothing usable in it at all. Every place that names an indoor
     * module — charts, live cards, param keys — has to derive it the same
     * way, or the switches stop matching the things they switch.
     *
     * Two modules sharing a name is a configuration mistake on the user's
     * side, and it does collapse their ids. This returns a list rather than
     * a map so it does not quietly drop the second one on top of that —
     * whatever the callers make of the collision, they see both modules.
     *
     * @return array<int,array<string,string>> slug, name, module_id.
     */
    public static function indoor_module_slugs(): array {
        $slugs = [];

        foreach ( NAWS_Database::get_modules( true ) as $module ) {
            if ( $module['module_type'] !== 'NAModule4' ) {
                continue;
            }

            // The slug from Netatmo's name, the label from the owner's: a
            // rename on the modules screen must not unhook saved switches.
            $slugs[] = [
                'slug'      => self::module_slug( $module['module_name'], $module['module_id'] ),
                'name'      => self::display_name( $module ),
                'module_id' => $module['module_id'],
            ];
        }

        return $slugs;
    }

    /**
     * The name a module is shown under: the owner's display name if set on
     * the modules screen, Netatmo's name otherwise.
     *
     * @param array<string,mixed> $module A row from NAWS_Database::get_modules().
     */
    public static function display_name( array $module ): string {
        $name = (string) ( $module['display_name'] ?? '' );
        return $name !== '' ? $name : (string) ( $module['module_name'] ?? '' );
    }

    /**
     * The owner's display name for the module of one type, '' if none is set.
     *
     * The live cards label outdoor and base station readings with a fixed
     * "Outdoor" / "Base" rather than the module's name; a display name given
     * on the modules screen replaces that badge. The first active module of
     * the type is the one meant, as in NAWS_Calc::module_id().
     */
    public static function type_display_name( string $type ): string {
        foreach ( NAWS_Database::get_modules( true ) as $module ) {
            if ( ( $module['module_type'] ?? '' ) === $type ) {
                return (string) ( $module['custom_name'] ?? '' );
            }
        }
        return '';
    }

    /**
     * The slug rule itself, in one place.
     *
     * Three callers derived it separately before — indoor_module_slugs(),
     * the live template and the settings screen — which is how the alias
     * table drifted apart, twice. A slug that differs by one character
     * between two of them silently unhooks a visibility switch from the
     * card it switches.
     *
     * @param string $name      Module name as Netatmo reports it.
     * @param string $module_id The module's MAC, used only when the name
     *                          has no usable character at all.
     */
    public static function module_slug( string $name, string $module_id ): string {
        $slug = preg_replace( '/[^a-z0-9]/', '', strtolower( $name ) );
        if ( $slug === '' ) {
            $slug = 'indoor' . substr( str_replace( ':', '', $module_id ), -4 );
        }

        return substr( $slug, 0, 16 );
    }

    /**
     * Module type behind each of the four fixed aliases.
     *
     * [naws_value module="outdoor"] has spoken this vocabulary since the
     * beginning; NAWS_Calc::module_id() resolves it, and the public
     * references below reuse it rather than inventing a second set of
     * names for the same four modules.
     *
     * @return array<string,string> alias => module type.
     */
    public static function module_type_aliases(): array {
        return [
            'outdoor' => 'NAModule1',
            'indoor'  => 'NAMain',
            'wind'    => 'NAModule2',
            'rain'    => 'NAModule3',
        ];
    }

    /**
     * Public reference for every module: the name the front end may see.
     *
     * A module_id is a MAC address. The browser has no use for it — it only
     * needs to say which module a chart or a reading belongs to — so what
     * travels into the markup and back through admin-ajax.php is this
     * reference instead, and the server turns it back into a module_id.
     *
     * References are built from the module type and, for indoor modules,
     * the same slug the cards and charts already carry in their ids, so
     * nothing is exposed that the page does not show anyway.
     *
     * Two modules cannot share a reference. Two modules sharing a *name*
     * is a user's configuration mistake and it does collapse chart ids
     * (see indoor_chart_defs()) — but a shared reference would send one
     * module's chart the other module's readings, so the second one is
     * numbered off.
     *
     * That numbering follows the module_id, not the position in the list.
     * get_modules() sorts by `is_active DESC, module_type, module_name`,
     * and for two modules of the same type carrying the same name all
     * three keys are equal — so switching one of them off moves the other
     * to the front. Numbering by position would hand the two references to
     * the opposite modules at that moment, and a page cached before it
     * would go on to ask for the wrong one.
     *
     * Inactive modules are listed too: their readings stay in the database,
     * and a reference that shifted when some other module was switched off
     * would invalidate every cached page on the site.
     *
     * @return array<string,string> reference => module_id.
     */
    public static function module_ref_map(): array {
        $modules = NAWS_Database::get_modules( false );

        // Which modules lay claim to the same name, in an order that only
        // depends on the modules themselves.
        $claims = [];
        foreach ( $modules as $module ) {
            $claims[ self::module_ref_base( $module ) ][] = $module['module_id'];
        }
        foreach ( $claims as &$ids ) {
            sort( $ids );
        }
        unset( $ids );

        $map = [];
        foreach ( $modules as $module ) {
            $base     = self::module_ref_base( $module );
            $position = (int) array_search( $module['module_id'], $claims[ $base ], true );
            $ref      = $position === 0 ? $base : $base . '-' . ( $position + 1 );

            $map[ $ref ] = $module['module_id'];
        }

        return $map;
    }

    /**
     * The name a module claims before collisions are settled.
     *
     * @param array<string,string> $module Row from the modules table.
     */
    private static function module_ref_base( array $module ): string {
        $type = $module['module_type'] ?? '';
        if ( $type === 'NAModule4' ) {
            return 'in-' . self::module_slug( $module['module_name'], $module['module_id'] );
        }

        // 'module' catches NAOldModule and anything Netatmo adds later:
        // a module without a reference could not be charted at all.
        return array_flip( self::module_type_aliases() )[ $type ] ?? 'module';
    }

    /**
     * admin-ajax.php for the public blocks, with the language of the page.
     *
     * admin-ajax.php does not know which page calls it: WordPress answers
     * there in the language of the site, or of the profile for whoever is
     * logged in. On an English page of a German site the pressure trend read
     * "stable" until the first refresh and "stabil" ever after. So the page
     * hands its language along, and NAWS_Ajax::use_page_locale() reads it.
     *
     * In the address rather than in the request body: every script posts to
     * the address it was given, so none of them has to know about this.
     */
    public static function public_ajax_url(): string {
        return admin_url( 'admin-ajax.php?naws_lang=' . rawurlencode( determine_locale() ) );
    }

    /**
     * The reference for one module, '' when the station has no such module.
     */
    public static function module_ref( string $module_id ): string {
        $ref = array_search( $module_id, self::module_ref_map(), true );

        return $ref === false ? '' : $ref;
    }

    /**
     * Resolve what the front end sent back to a module_id.
     *
     * Returns null rather than an empty string when nothing matches, and
     * the callers have to tell the two apart: an unresolvable reference
     * that fell through as "no filter" would answer with every module's
     * readings instead of a refusal.
     *
     * A raw module_id is still accepted. Pages cached before an update
     * carry one, and so does the documented NAWS_Chart JS interface, which
     * takes a module_id from whoever calls it. Case-insensitively, because
     * that was a real bug once: a hand-written uppercase MAC matched
     * nothing at all.
     *
     * @return string|null The module_id, or null when the reference names
     *                     no module of this station.
     */
    public static function resolve_module_ref( string $ref ): ?string {
        if ( $ref === '' ) {
            return null;
        }

        $map = self::module_ref_map();
        $key = strtolower( $ref );
        if ( isset( $map[ $key ] ) ) {
            return $map[ $key ];
        }

        foreach ( $map as $module_id ) {
            if ( strcasecmp( $module_id, $ref ) === 0 ) {
                return $module_id;
            }
        }

        return null;
    }

    /**
     * Yearly-comparison chart definitions for the indoor modules.
     *
     * An NAModule4 does not store its readings in the temp_* columns — those
     * carry the station's outdoor values — but in indoor_temp_avg and
     * indoor_humidity_avg, on its own row per day. So each indoor module
     * needs its own pair of charts, and the history template and the
     * visibility switches in the settings both need the same list. They used
     * to build it twice, each with its own copy of the slug rule.
     *
     * The temperature chart comes first: it is what the module is mainly
     * for. The humidity id is unchanged from when it was the only one, so a
     * chart somebody switched off stays switched off.
     *
     * @return array<int,array<string,string>> id, module_id, module_name,
     *         field, param, label, unit.
     */
    public static function indoor_chart_defs(): array {
        $defs = [];

        foreach ( self::indoor_module_slugs() as $module ) {
            foreach ( [
                [ 'indoor_temp_',     'indoor_temp_avg',     'Temperature', 'param_temperature' ],
                [ 'indoor_humidity_', 'indoor_humidity_avg', 'Humidity',    'param_humidity' ],
            ] as [ $prefix, $field, $param, $lang_key ] ) {
                $defs[] = [
                    'id'          => $prefix . $module['slug'],
                    'module_id'   => $module['module_id'],
                    'module_name' => $module['name'],
                    'field'       => $field,
                    'param'       => $param,
                    'label'       => $module['name'] . ' – ' . naws_label( $lang_key ),
                    'unit'        => self::get_unit( $param ),
                ];
            }
        }

        return $defs;
    }

    /**
     * How many days of raw readings to keep, or null while the retention
     * is switched off.
     *
     * Two settings speak here: the switch `retention_enabled` (off unless
     * set — an update must not start deleting anything) and the number of
     * days `data_retention`, never below 30 and 365 when unset or unusable.
     * The nightly purge and the wind rose's "everything kept" label both
     * read the pair through this one method.
     *
     * @param array|null $settings The naws_settings array, or null to load it.
     */
    public static function retention_days( ?array $settings = null ): ?int {
        if ( $settings === null ) {
            $settings = get_option( 'naws_settings', [] );
            $settings = is_array( $settings ) ? $settings : [];
        }
        if ( empty( $settings['retention_enabled'] ) ) {
            return null;
        }
        $days = intval( $settings['data_retention'] ?? 0 );
        return $days > 0 ? max( 30, $days ) : 365;
    }

    public static function get_unit( $parameter ) {
        $options  = get_option( 'naws_settings', [] );
        $temp_u   = $options['temperature_unit'] ?? 'C';
        $wind_u   = $options['wind_unit']        ?? 'kmh';
        $press_u  = $options['pressure_unit']    ?? 'mbar';
        $rain_u   = $options['rain_unit']        ?? 'mm';

        $temp_label = $temp_u === 'F' ? '°F' : '°C';
        $units = [
            'Temperature'      => $temp_label,
            'min_temp'         => $temp_label,
            'max_temp'         => $temp_label,
            'date_min_temp'    => $temp_label,
            'date_max_temp'    => $temp_label,
            'CO2'              => 'ppm',
            'Humidity'         => '%',
            'Noise'            => 'dB',
            'Pressure'         => $press_u === 'inHg' ? 'inHg' : ( $press_u === 'mmHg' ? 'mmHg' : 'mbar' ),
            'AbsolutePressure' => $press_u === 'inHg' ? 'inHg' : ( $press_u === 'mmHg' ? 'mmHg' : 'mbar' ),
            'Rain'             => $rain_u === 'in' ? 'in' : 'mm',
            'sum_rain_1'       => $rain_u === 'in' ? 'in' : 'mm',
            'sum_rain_24'      => $rain_u === 'in' ? 'in' : 'mm',
            'WindStrength'     => self::wind_unit_label( $wind_u ),
            'GustStrength'     => self::wind_unit_label( $wind_u ),
            'max_wind_str'     => self::wind_unit_label( $wind_u ),
            'WindAngle'        => '°',
            'GustAngle'        => '°',
            'health_idx'       => '',
        ];
        return $units[ $parameter ] ?? '';
    }

    public static function wind_unit_label_public( $unit ) {
        return self::wind_unit_label( $unit );
    }

    private static function wind_unit_label( $unit ) {
        $labels = [ 'kmh' => 'km/h', 'ms' => 'm/s', 'mph' => 'mph', 'kn' => 'kn' ];
        return $labels[ $unit ] ?? 'km/h';
    }

    public static function format_value( $parameter, $value ) {
        $options = get_option( 'naws_settings', [] );

        $temp_params = [ 'Temperature', 'min_temp', 'max_temp', 'date_min_temp', 'date_max_temp' ];
        if ( in_array( $parameter, $temp_params, true ) ) {
            if ( ( $options['temperature_unit'] ?? 'C' ) === 'F' ) {
                $value = $value * 9 / 5 + 32;
            }
            return round( $value, 1 );
        }

        if ( in_array( $parameter, [ 'Rain', 'sum_rain_1', 'sum_rain_24' ], true ) ) {
            if ( ( $options['rain_unit'] ?? 'mm' ) === 'in' ) {
                return round( $value / 25.4, 3 );
            }
            return round( $value, 1 );
        }

        if ( in_array( $parameter, [ 'Pressure', 'AbsolutePressure' ], true ) ) {
            $unit = $options['pressure_unit'] ?? 'mbar';
            if ( $unit === 'inHg' ) return round( $value * 0.02953, 2 );
            if ( $unit === 'mmHg' ) return round( $value * 0.75006, 1 );
            return round( $value, 1 );
        }

        if ( in_array( $parameter, [ 'WindStrength', 'GustStrength', 'max_wind_str' ], true ) ) {
            $unit = $options['wind_unit'] ?? 'kmh';
            if ( $unit === 'ms' )  return round( $value / 3.6, 1 );
            if ( $unit === 'mph' ) return round( $value * 0.62137, 1 );
            if ( $unit === 'kn' )  return round( $value * 0.53996, 1 );
            return round( $value, 1 );
        }

        if ( $parameter === 'CO2' )      return intval( $value );
        if ( $parameter === 'Noise' )    return intval( $value );
        if ( $parameter === 'Humidity' ) return intval( $value );

        return round( $value, 2 );
    }

    /**
     * A reading as text in the site's language: converted and rounded like
     * format_value(), which stays a number for JSON and arithmetic, then
     * written with the locale's separators — "1.019,1" in German, "1,019.1"
     * in English. See display_number() for the decimals.
     *
     * @param string   $parameter Netatmo parameter name.
     * @param float    $value     Value in the base unit.
     * @param int|null $decimals  Fixed decimals; null keeps what format_value() left.
     */
    public static function display_value( $parameter, $value, $decimals = null ): string {
        return self::display_number( self::format_value( $parameter, (float) $value ), $decimals );
    }

    /**
     * A number with the locale's separators. Without $decimals (or with a
     * negative one) it keeps the decimals it has: 23.4 stays one, 23.0 has
     * none — the way the number printed before, only with the right mark.
     *
     * @param float|int $value
     * @param int|null  $decimals
     */
    public static function display_number( $value, $decimals = null ): string {
        $value = (float) $value;
        if ( $decimals === null || $decimals < 0 ) {
            $s        = rtrim( rtrim( sprintf( '%.6F', $value ), '0' ), '.' );
            $dot      = strpos( $s, '.' );
            $decimals = $dot === false ? 0 : strlen( $s ) - $dot - 1;
        }
        return number_format_i18n( $value, $decimals );
    }

    /**
     * Was im Tooltip einer Heatmap-Kachel steht.
     *
     * Die Farbe der Kachel kommt aus dem gespeicherten Celsius-Wert, die
     * Beschriftung aus der eingestellten Einheit — hier wird umgerechnet.
     * Ein aus Minimum und Maximum gerechneter Wert sagt das dazu: er ist
     * eine andere Definition von "Tagesmittel" als der gespeicherte
     * Durchschnitt, und wer die Karte liest, soll das sehen koennen.
     *
     * @param float|null  $value   Grad Celsius, oder null fuer keinen Messwert.
     * @param string|null $source  'avg', 'minmax' oder null.
     */
    public static function heatmap_label( $value, $source = null ) {
        if ( $value === null || $value === '' ) {
            return __( 'No reading', 'xtx-integration-for-netatmo' );
        }

        $text = self::display_value( 'Temperature', $value ) . ' ' . self::get_unit( 'Temperature' );

        if ( $source === 'minmax' ) {
            /* translators: %s is a temperature that already carries its unit, e.g. "6 °C". */
            $text = sprintf( __( '%s · computed from min and max', 'xtx-integration-for-netatmo' ), $text );
        }

        return $text;
    }

    /**
     * Was im Tooltip einer Kachel der Regenkarte steht (seit 2.2.1).
     *
     * Die Farbe kommt aus dem gespeicherten Millimeterwert, die
     * Beschriftung aus der eingestellten Einheit. Ein trockener Tag sagt
     * "Trocken" statt "0 mm" — das ist die Antwort auf die Frage, die man
     * der Kachel stellt, und unterscheidet ihn hoerbar von "Kein Messwert".
     *
     * @param float|null $mm  Tagessumme in Millimetern, oder null.
     */
    public static function rain_heatmap_label( $mm ) {
        if ( $mm === null || $mm === '' ) {
            return __( 'No reading', 'xtx-integration-for-netatmo' );
        }
        if ( (float) $mm <= 0 ) {
            return _x( 'Dry', 'a day without precipitation', 'xtx-integration-for-netatmo' );
        }
        return self::display_value( 'Rain', $mm ) . ' ' . self::get_unit( 'Rain' );
    }

    /**
     * Minutes after which the newest reading counts as outdated: half an hour,
     * or three fetch intervals where those are longer.
     */
    public static function stale_after_minutes(): int {
        $options  = get_option( 'naws_settings', [] );
        $interval = (int) ( $options['cron_interval'] ?? 10 );
        // 5 to 120 minutes, the schedules NAWS_Cron offers.
        $interval = $interval > 0 ? max( 5, min( 120, $interval ) ) : 10;
        return max( 30, 3 * $interval );
    }

    /**
     * Air pressure now against about three hours ago.
     *
     * The newer value is the very reading the pressure card shows, the older
     * one is of the same parameter and module, from a window around the three
     * hours. An outdated reading or a gap in the data means no trend, not a
     * wrong one.
     *
     * @param int|null   $now  Current time, for tests.
     * @param array|null $rows The readings the page is being sent, null to read them.
     * @return array{trend:string,diff:float}|null diff in hPa; null without a trend.
     */
    public static function pressure_trend( ?int $now = null, ?array $rows = null ): ?array {
        global $wpdb;
        if ( ! isset( $wpdb ) ) {
            return null;
        }
        $now    = $now ?? time();
        $stale  = self::stale_after_minutes();
        // Half-width of the window: 30 minutes, wider when the station is
        // fetched so rarely that no reading would fall into it.
        $window = max( 30, (int) ( $stale / 6 ) + 10 ) * 60;

        // Extra indoor modules have cards of their own, not the pressure card.
        $extra = [];
        foreach ( NAWS_Database::get_modules() as $module ) {
            if ( ( $module['module_type'] ?? '' ) === 'NAModule4' ) {
                $extra[] = $module['module_id'];
            }
        }
        // As live-boot.js picks the card: the first row of the response, which
        // keeps the order of get_latest_readings(), sea-level pressure before
        // absolute pressure. With two base stations the trend stays with the
        // one shown.
        $latest = null;
        $param  = '';
        $rows   = $rows ?? NAWS_Database::get_latest_readings();
        foreach ( [ 'Pressure', 'AbsolutePressure' ] as $candidate ) {
            foreach ( $rows as $row ) {
                if ( $row['parameter'] === $candidate && ! in_array( $row['module_id'], $extra, true ) ) {
                    $latest = $row;
                    $param  = $candidate;
                    break 2;
                }
            }
        }
        if ( ! $latest || (int) $latest['recorded_at'] < $now - $stale * 60 ) {
            return null;
        }

        $table   = $wpdb->prefix . NAWS_TABLE_READINGS;
        $target  = (int) $latest['recorded_at'] - 3 * 3600;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is prefix+constant; live display, no caching appropriate
        $earlier = $wpdb->get_row( $wpdb->prepare(
            "SELECT value FROM {$table}
             WHERE module_id = %s AND parameter = %s AND recorded_at BETWEEN %d AND %d
             ORDER BY ABS(CAST(recorded_at AS SIGNED) - %d) LIMIT 1",
            $latest['module_id'], $param, $target - $window, $target + $window, $target
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( ! $earlier ) {
            return null;
        }
        $diff  = round( (float) $latest['value'] - (float) $earlier['value'], 1 );
        $trend = $diff > 1.5 ? 'up' : ( $diff < -1.5 ? 'down' : 'stable' );
        return [ 'trend' => $trend, 'diff' => $diff ];
    }

    /**
     * The trend line under the pressure card, '' without a trend. The
     * difference is written like the card's value: configured unit, the
     * site's decimal mark.
     */
    public static function pressure_trend_html( ?array $rows = null ): string {
        $data = self::pressure_trend( null, $rows );
        if ( $data === null ) {
            return '';
        }
        $arrows = [
            'up'     => '<line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/>',
            'down'   => '<line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/>',
            'stable' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        ];
        $labels = [
            'up'     => __( 'rising', 'xtx-integration-for-netatmo' ),
            'down'   => __( 'falling', 'xtx-integration-for-netatmo' ),
            'stable' => __( 'stable', 'xtx-integration-for-netatmo' ),
        ];

        $unit     = self::get_unit( 'Pressure' );
        $decimals = $unit === 'inHg' ? 2 : 1;
        $diff     = (float) self::format_value( 'Pressure', $data['diff'] );
        $text     = $labels[ $data['trend'] ];
        if ( round( $diff, $decimals ) !== 0.0 ) {
            $text .= ' (' . ( $diff > 0 ? '+' : '' ) . self::display_number( $diff, $decimals ) . ' ' . $unit . ')';
        }

        return '<div class="naws-press-trend naws-trend-' . $data['trend'] . '">'
            . '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">'
            . $arrows[ $data['trend'] ] . '</svg>'
            . '<span>' . esc_html( $text ) . '</span></div>';
    }

    public static function get_co2_level( $ppm ) {
        if ( $ppm < 800 )  return [ 'level' => 'excellent', 'color' => '#10b981', 'label' => __( 'Excellent', 'xtx-integration-for-netatmo' ) ];
        if ( $ppm < 1000 ) return [ 'level' => 'good',      'color' => '#84cc16', 'label' => __( 'Good', 'xtx-integration-for-netatmo' ) ];
        if ( $ppm < 1500 ) return [ 'level' => 'fair',      'color' => '#f59e0b', 'label' => _x( 'Fair', 'co2_fair', 'xtx-integration-for-netatmo' ) ];
        if ( $ppm < 2000 ) return [ 'level' => 'poor',      'color' => '#f97316', 'label' => __( 'Poor', 'xtx-integration-for-netatmo' ) ];
        return                    [ 'level' => 'unhealthy',  'color' => '#ef4444', 'label' => __( 'Unhealthy', 'xtx-integration-for-netatmo' ) ];
    }

    /**
     * The last signal of a device as 1–4 bars, for the Modules page.
     *
     * The base station reports its Wi-Fi (wifi_status), every other module
     * its radio link to the base station (rf_status). Both are Netatmo's raw
     * values, lower is better. The weak and fair limits are the ones the
     * e-mail rules use (86/71 for Wi-Fi, 90/80 for radio); 56 and 70 split
     * the rest into good and excellent.
     *
     * @param  string          $module_type NAMain, NAModule1 …
     * @param  int|string|null $wifi        wifi_status as stored.
     * @param  int|string|null $rf          rf_status as stored.
     * @return array{kind:string,kind_label:string,raw:int,bars:int,color:string,label:string}|null
     *         Null when the device has not reported the value yet.
     */
    public static function signal_level( $module_type, $wifi, $rf ) {
        $is_main = ( $module_type === 'NAMain' );
        $raw     = $is_main ? $wifi : $rf;
        if ( $raw === null || $raw === '' ) {
            return null;
        }
        $raw    = (int) $raw;
        $limits = $is_main ? [ 86, 71, 56 ] : [ 90, 80, 70 ];

        if ( $raw >= $limits[0] )     { $bars = 1; $color = '#ef4444'; $label = _x( 'Weak', 'signal strength', 'xtx-integration-for-netatmo' ); }
        elseif ( $raw >= $limits[1] ) { $bars = 2; $color = '#f59e0b'; $label = _x( 'Fair', 'signal strength', 'xtx-integration-for-netatmo' ); }
        elseif ( $raw >= $limits[2] ) { $bars = 3; $color = '#10b981'; $label = _x( 'Good', 'signal strength', 'xtx-integration-for-netatmo' ); }
        else                          { $bars = 4; $color = '#10b981'; $label = _x( 'Excellent', 'signal strength', 'xtx-integration-for-netatmo' ); }

        return [
            'kind'       => $is_main ? 'wifi' : 'rf',
            'kind_label' => $is_main ? __( 'Wi-Fi', 'xtx-integration-for-netatmo' ) : _x( 'Radio', 'signal type', 'xtx-integration-for-netatmo' ),
            'raw'        => $raw,
            'bars'       => $bars,
            'color'      => $color,
            'label'      => $label,
        ];
    }

    /**
     * The compass code of a direction in degrees, translated (since 1.9.12:
     * a German visitor reads "OSO", not "ESE"). The codes stay the keys of
     * naws_label(), so nothing that compares against them changes.
     */
    public static function degrees_to_compass( $deg ) {
        $directions = [ 'N','NNE','NE','ENE','E','ESE','SE','SSE','S','SSW','SW','WSW','W','WNW','NW','NNW' ];
        $i = ( ( (int) round( (float) $deg / 22.5 ) ) % 16 + 16 ) % 16;
        return naws_label( 'compass_' . strtolower( $directions[ $i ] ) );
    }

    public static function get_all_parameters() {
        return [
            'Temperature'      => __( 'Temperature', 'xtx-integration-for-netatmo' ),
            'CO2'              => __( 'CO₂ Concentration', 'xtx-integration-for-netatmo' ),
            'Humidity'         => _x( 'Humidity', 'param_humidity', 'xtx-integration-for-netatmo' ),
            'Noise'            => __( 'Noise Level', 'xtx-integration-for-netatmo' ),
            'Pressure'         => __( 'Pressure (relative)', 'xtx-integration-for-netatmo' ),
            'AbsolutePressure' => __( 'Pressure (absolute)', 'xtx-integration-for-netatmo' ),
            'Rain'             => __( 'Precipitation', 'xtx-integration-for-netatmo' ),
            'sum_rain_1'       => __( 'Total last hour', 'xtx-integration-for-netatmo' ),
            'sum_rain_24'      => __( 'Total last 24h', 'xtx-integration-for-netatmo' ),
            'min_temp'         => __( 'Min Temperature (day)', 'xtx-integration-for-netatmo' ),
            'max_temp'         => __( 'Max Temperature (day)', 'xtx-integration-for-netatmo' ),
            'WindStrength'     => __( 'Wind Speed', 'xtx-integration-for-netatmo' ),
            'WindAngle'        => __( 'Wind Direction (compass)', 'xtx-integration-for-netatmo' ),
            'GustStrength'     => __( 'Gust Speed', 'xtx-integration-for-netatmo' ),
            'GustAngle'        => __( 'Gust Direction', 'xtx-integration-for-netatmo' ),
            'health_idx'       => 'Health Index',
        ];
    }

    public static function module_type_label( $type ) {
        $labels = [
            'NAMain'    => __( 'Base station (Indoor)', 'xtx-integration-for-netatmo' ),
            'NAModule1' => __( 'Outdoor Module', 'xtx-integration-for-netatmo' ),
            'NAModule2' => __( 'Wind Gauge', 'xtx-integration-for-netatmo' ),
            'NAModule3' => __( 'Rain Gauge', 'xtx-integration-for-netatmo' ),
            'NAModule4' => __( 'Indoor module (NAModule4)', 'xtx-integration-for-netatmo' ),
            'NHC'       => 'Home Coach',
        ];
        return $labels[ $type ] ?? $type;
    }
    /**
     * Start of a period written the way the shortcodes document it.
     *
     * The reference tells people to write 24h, 7d, 30d, and PHP does not
     * read those as durations at all: strtotime( '-24h' ) lands tomorrow
     * rather than yesterday and strtotime( '-365d' ) fails outright. Both
     * put the start of the range behind its end, which returns nothing and
     * looks like a station with no data. The shorthand is therefore spelled
     * out here before it reaches the parser.
     *
     * A bare "m" is deliberately not a unit: it reads as either minutes or
     * months depending on who is looking, and neither guess is safe. Write
     * "months" for months.
     *
     * Anything strtotime does understand still works. A value it cannot
     * place, or one that would start in the future, falls back to the
     * documented default of 24 hours rather than to the epoch: a range
     * beginning at 0 quietly returns the oldest rows instead of the newest.
     */
    /**
     * The site timezone's UTC offset in force over a time range, as
     * [ until, offset ] pairs: the offset applies to times before 'until';
     * the last pair runs to PHP_INT_MAX. One pair when no DST change falls
     * inside the range.
     *
     * @since 2.2.0
     * @return array<int, array{0:int,1:int}>
     */
    public static function tz_segments( int $from, int $to ): array {
        $from  = max( 0, $from );
        $trans = naws_timezone()->getTransitions( $from, max( $from, $to ) );
        if ( ! is_array( $trans ) || $trans === [] ) {
            return [ [ PHP_INT_MAX, (int) naws_timezone()->getOffset( new DateTimeImmutable( '@' . $from ) ) ] ];
        }
        $seg = [];
        $n   = count( $trans );
        for ( $i = 0; $i < $n; $i++ ) {
            $seg[] = [ $i + 1 < $n ? (int) $trans[ $i + 1 ]['ts'] : PHP_INT_MAX, (int) $trans[ $i ]['offset'] ];
        }
        return $seg;
    }

    /** Local midnight (as a timestamp) of the day $ts falls on, given tz_segments(). @since 2.2.0 */
    public static function local_day_start( int $ts, array $segments ): int {
        $off = (int) end( $segments )[1];
        foreach ( $segments as [ $until, $o ] ) {
            if ( $ts < $until ) {
                $off = (int) $o;
                break;
            }
        }
        return (int) ( floor( ( $ts + $off ) / 86400 ) * 86400 - $off );
    }

    /**
     * SQL for local_day_start() on a column: each row gets the offset that
     * was in force at its own time, so a winter day queried in summer keeps
     * its date. Integers only — safe to place in a query.
     *
     * @since 2.2.0
     */
    public static function local_day_bucket_sql( string $column, array $segments ): string {
        $col = preg_replace( '/[^A-Za-z0-9_.]/', '', $column );
        if ( count( $segments ) === 1 ) {
            $off = (string) (int) $segments[0][1];
        } else {
            $off  = 'CASE';
            $last = count( $segments ) - 1;
            foreach ( $segments as $i => [ $until, $o ] ) {
                $off .= $i < $last ? ' WHEN ' . $col . ' < ' . (int) $until . ' THEN ' . (int) $o : ' ELSE ' . (int) $o . ' END';
            }
        }
        return 'FLOOR((' . $col . ' + ' . $off . ')/86400)*86400 - ' . $off;
    }
    /**
     * Midnight, in the site's timezone, that opens the last $days calendar
     * days including today. Seven days on the 13th start on the 7th 00:00 —
     * "now minus 7 x 24 h" would reach into an eighth day.
     *
     * @since 2.2.0
     */
    public static function calendar_start( int $days, ?int $now = null ): int {
        $days  = max( 1, min( 3660, $days ) ); // ten years, as the windrose
        $today = ( new DateTimeImmutable( '@' . ( $now ?? time() ) ) )->setTimezone( naws_timezone() )->setTime( 0, 0 );
        $start = $today->modify( '-' . ( $days - 1 ) . ' days' );
        return $start ? $start->getTimestamp() : $today->getTimestamp();
    }

    /**
     * How many whole days a period string like "7d" or "2w" spans; null for
     * periods not counted in days ("24h", "3months").
     *
     * @since 2.2.0
     */
    public static function period_days( string $period ): ?int {
        $period = strtolower( trim( ltrim( trim( $period ), '-' ) ) );
        // At most five digits: a longer number is a typo, not a period.
        if ( ! preg_match( '/^(\d{1,5})\s*([a-z]+)$/', $period, $m ) ) {
            return null;
        }
        if ( in_array( $m[2], [ 'd', 'day', 'days' ], true ) ) {
            return (int) $m[1];
        }
        if ( in_array( $m[2], [ 'w', 'week', 'weeks' ], true ) ) {
            return (int) $m[1] * 7;
        }
        return null;
    }

    public static function period_start( string $period, ?int $now = null ): int {
        $now    = $now ?? time();
        $period = strtolower( trim( ltrim( trim( $period ), '-' ) ) );

        $units = [
            'h' => 'hours',  'hour'  => 'hours',  'hours'  => 'hours',
            'd' => 'days',   'day'   => 'days',   'days'   => 'days',
            'w' => 'weeks',  'week'  => 'weeks',  'weeks'  => 'weeks',
            'y' => 'years',  'year'  => 'years',  'years'  => 'years',
            'month' => 'months', 'months' => 'months',
        ];

        if ( preg_match( '/^(\d+)\s*([a-z]+)$/', $period, $parts ) && isset( $units[ $parts[2] ] ) ) {
            $ts = strtotime( '-' . $parts[1] . ' ' . $units[ $parts[2] ], $now );
            if ( $ts !== false && $ts <= $now ) return $ts;
        }

        $ts = strtotime( '-' . $period, $now );
        if ( $ts !== false && $ts <= $now ) return $ts;

        return (int) strtotime( '-24 hours', $now );
    }
    /**
     * The format a locale writes a clock time in.
     *
     * German appends "Uhr" after the time, English appends nothing — which
     * leaves the English format as the bare placeholder. There is no English
     * word here to translate, so the string has to look like this, and the
     * i18n sniff is answered once here instead of at every call site.
     */
    public static function clock_format(): string {
        /* translators: %s is a clock time such as 06:12. Add a suffix if your language uses one; German renders "06:12 Uhr". */
        return _x( '%s', 'clock time', 'xtx-integration-for-netatmo' ); // phpcs:ignore WordPress.WP.I18n.NoEmptyStrings -- the English format is a bare placeholder by nature, see the docblock above.
    }

    /** A clock time rendered the way the locale writes it. */
    public static function clock_time( string $time ): string {
        return sprintf( self::clock_format(), $time );
    }
}
