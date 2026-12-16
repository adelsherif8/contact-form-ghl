<?php
/**
 * The numbers behind the Analytics screen, in one place.
 *
 * The normal view and the before/after comparison both read through here, so
 * a window can never be counted one way in one place and another way in
 * another. Read-only: nothing in this file writes an event or an entry.
 *
 * Form filter: '' = every form (the "All Forms" view), or one of
 * contact / aligner / implant.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cfg_an_forms(): array {
    return [ 'contact', 'aligner', 'implant' ];
}

function cfg_an_form_labels(): array {
    return [ 'contact' => 'Contact Form', 'aligner' => 'Aligner Quiz', 'implant' => 'Implant Estimator' ];
}

function cfg_an_form_colors(): array {
    return [ 'contact' => '#2271b1', 'aligner' => '#7c3aed', 'implant' => '#0891b2' ];
}

function cfg_an_clean_form( $form ): string {
    $form = sanitize_key( (string) $form );
    return in_array( $form, cfg_an_forms(), true ) ? $form : '';
}

function cfg_an_has_events(): bool {
    static $has = null;
    if ( $has === null ) {
        global $wpdb;
        $t   = $wpdb->prefix . 'cfg_events';
        $has = $wpdb->get_var( "SHOW TABLES LIKE '{$t}'" ) === $t;
    }
    return $has;
}

function cfg_an_days( string $from, string $to ): int {
    return max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) + 1 );
}

/** created_at inside [from, to] (whole days), optionally leaving out some days. */
function cfg_an_where( string $from, string $to, array $exclude_days = [] ): string {
    global $wpdb;
    $w = $wpdb->prepare( 'created_at >= %s AND created_at < %s', $from . ' 00:00:00', date( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00' );
    $exclude_days = array_values( array_filter( $exclude_days, fn( $d ) => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) ) );
    if ( $exclude_days ) {
        $w .= ' AND DATE(created_at) NOT IN (' . implode( ',', array_map( fn( $d ) => $wpdb->prepare( '%s', $d ), $exclude_days ) ) . ')';
    }
    return $w;
}

/**
 * Entries filter. The "All Forms" view counts every entry (review form
 * included) exactly as the screen always has; a form view counts that form.
 */
function cfg_an_entry_filter( string $form ): string {
    /* Same three lead forms as the conversion maths, so every card agrees (reviews are not leads). */
    return cfg_an_metric_filter( $form );
}

/** Conversion maths only ever uses the three tracked forms. */
function cfg_an_metric_filter( string $form ): string {
    global $wpdb;
    return $form === '' ? "form_type IN ('contact','aligner','implant')" : $wpdb->prepare( 'form_type=%s', $form );
}

/* ═══════════════════════════════════════════════════════════════
   One window of every figure the overview charts show.
   ═══════════════════════════════════════════════════════════════ */
function cfg_an_collect( string $from, string $to, string $form = '' ): array {
    global $wpdb;
    $en  = $wpdb->prefix . 'cfg_entries';
    $evt = $wpdb->prefix . 'cfg_events';
    $w   = cfg_an_where( $from, $to );
    $ef  = cfg_an_entry_filter( $form );

    $out = [
        'from'    => $from,
        'to'      => $to,
        'days'    => cfg_an_days( $from, $to ),
        'form'    => $form,
        'has_ev'  => cfg_an_has_events(),
        'total'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$en} WHERE {$w} AND {$ef}" ),
        'errors'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$en} WHERE ghl_status='error' AND {$w} AND {$ef}" ),
        'src'     => [ 'Google Ads' => 0, 'UTM Campaign' => 0, 'Other / not tagged' => 0 ],
        'cr'      => [],
        'calls'   => [],
        'call_sess' => [],
    ];
    $out['success'] = $out['total'] - $out['errors'];
    $out['success_pct'] = $out['total'] > 0 ? (int) round( $out['success'] / $out['total'] * 100 ) : null; // null = no leads in range

    foreach ( (array) $wpdb->get_col( "SELECT meta FROM {$en} WHERE {$w} AND {$ef}" ) as $m ) {
        $d = json_decode( (string) $m, true ) ?: [];
        if ( ! empty( $d['gclid'] ) )            $out['src']['Google Ads']++;
        elseif ( ! empty( $d['utm_campaign'] ) ) $out['src']['UTM Campaign']++;
        else                                     $out['src']['Other / not tagged']++;
    }

    /* Event counts per form: unique sessions. 'complete' is replaced by the
       entries table below, which is the source of truth for submissions. */
    foreach ( array_merge( cfg_an_forms(), [ '_all' ] ) as $k ) $out['cr'][ $k ] = [];
    if ( $out['has_ev'] ) {
        foreach ( (array) $wpdb->get_results(
            "SELECT form_type, event_type, COUNT(DISTINCT session_id) AS cnt FROM {$evt}
             WHERE {$w} AND form_type IN ('contact','aligner','implant') GROUP BY form_type, event_type", ARRAY_A ) as $r ) {
            $out['cr'][ $r['form_type'] ][ $r['event_type'] ] = (int) $r['cnt'];
        }
        foreach ( (array) $wpdb->get_results(
            "SELECT event_type, COUNT(DISTINCT form_type, session_id) AS cnt FROM {$evt} WHERE {$w} AND form_type IN ('contact','aligner','implant') GROUP BY event_type", ARRAY_A ) as $r ) {
            $out['cr']['_all'][ $r['event_type'] ] = (int) $r['cnt'];
        }
        /* Calls: every tap, plus unique sessions. */
        foreach ( (array) $wpdb->get_results(
            "SELECT form_type, COUNT(*) AS cnt, COUNT(DISTINCT session_id) AS sess FROM {$evt} WHERE event_type='call' AND {$w} GROUP BY form_type", ARRAY_A ) as $r ) {
            $out['calls'][ $r['form_type'] ]     = (int) $r['cnt'];
            $out['call_sess'][ $r['form_type'] ] = (int) $r['sess'];
        }
        $out['calls']['_all']     = array_sum( $out['calls'] );
        $out['call_sess']['_all'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT form_type, session_id) FROM {$evt} WHERE event_type='call' AND {$w}" );
    }
    $all_complete = 0;
    $sub = [];
    foreach ( (array) $wpdb->get_results(
        "SELECT form_type, COUNT(*) AS cnt FROM {$en} WHERE {$w} AND form_type IN ('contact','aligner','implant') GROUP BY form_type", ARRAY_A ) as $r ) {
        $sub[ $r['form_type'] ] = (int) $r['cnt'];
    }
    foreach ( cfg_an_forms() as $ft ) {
        $out['cr'][ $ft ]['complete'] = $sub[ $ft ] ?? 0;
        $all_complete += $sub[ $ft ] ?? 0;
    }
    $out['cr']['_all']['complete'] = $all_complete;

    return $out;
}

/** Fixed periods for the Quick Stats card (they do not follow the range). */
function cfg_an_quick( string $form = '' ): array {
    global $wpdb;
    $en = $wpdb->prefix . 'cfg_entries';
    $ef = cfg_an_entry_filter( $form );
    $today = current_time( 'Y-m-d' );
    return [
        'today' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$en} WHERE " . cfg_an_where( $today, $today ) . " AND {$ef}" ),
        'week'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$en} WHERE " . cfg_an_where( date( 'Y-m-d', strtotime( $today . ' -6 days' ) ), $today ) . " AND {$ef}" ),
        'all'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$en} WHERE {$ef}" ),
    ];
}

/** "Today" column of the conversion table: event sessions + entries, per form. */
function cfg_an_today_cr(): array {
    $today = current_time( 'Y-m-d' );
    $d     = cfg_an_collect( $today, $today, '' );
    return [ 'cr' => $d['cr'], 'calls' => $d['calls'] ];
}

/**
 * Per-day rows for the daily chart and the conversion line, filled so empty
 * days are still columns. cnt counts entries (every form in the All view),
 * forms splits them, start/complete are unique event sessions.
 */
function cfg_an_daily( string $from, string $to, string $form = '' ): array {
    global $wpdb;
    $en = $wpdb->prefix . 'cfg_entries';
    $w  = cfg_an_where( $from, $to );
    $ef = cfg_an_entry_filter( $form );

    $map = [];
    foreach ( (array) $wpdb->get_results(
        "SELECT DATE(created_at) AS day, form_type, COUNT(*) AS cnt FROM {$en} WHERE {$w} AND {$ef} GROUP BY DATE(created_at), form_type", ARRAY_A ) as $r ) {
        $map[ $r['day'] ][ $r['form_type'] ] = (int) $r['cnt'];
    }
    $evmap = [];
    if ( cfg_an_has_events() ) {
        $evt = $wpdb->prefix . 'cfg_events';
        $ff  = cfg_an_metric_filter( $form );
        foreach ( (array) $wpdb->get_results(
            "SELECT DATE(created_at) AS day, event_type, COUNT(DISTINCT form_type, session_id) AS cnt FROM {$evt}
             WHERE {$w} AND {$ff} AND event_type='start' GROUP BY DATE(created_at), event_type", ARRAY_A ) as $r ) {
            $evmap[ $r['day'] ][ $r['event_type'] ] = (int) $r['cnt'];
        }
    }
    $out  = [];
    $days = cfg_an_days( $from, $to );
    for ( $i = 0; $i < $days; $i++ ) {
        $d     = date( 'Y-m-d', strtotime( "+{$i} days", strtotime( $from ) ) );
        $forms = $map[ $d ] ?? [];
        $out[] = [
            'date'     => $d,
            'day'      => date( 'M j', strtotime( $d ) ),
            'day_full' => date( 'D, M j Y', strtotime( $d ) ),
            'cnt'      => array_sum( $forms ),
            'forms'    => $forms,
            'start'    => $evmap[ $d ]['start'] ?? 0,
            'complete' => array_sum( $forms ), // leads = entries, exactly what the Daily Submissions bars show
        ];
    }
    return $out;
}

/* ═══════════════════════════════════════════════════════════════
   Implant / aligner step funnels (direct vs via a landing page) and
   drop-off points, for one window. Same queries the screen always ran.
   ═══════════════════════════════════════════════════════════════ */
function cfg_an_imp_order(): array {
    return [ 'router','a1','a2','a3','a4','m1','m2','m3','m4','m5','b1','b2','b3','ins','offer','lead','result-single','result-multiple','result-fullarch','summary' ];
}

function cfg_an_alg_order(): array {
    $cfg = cfg_aligner_get();
    return array_values( array_map( function ( $step, $i ) {
        $fk = $step['field_key'] ?? '';
        return $fk ?: ( 'step_' . $i );
    }, $cfg, array_keys( $cfg ) ) );
}

function cfg_an_step_funnels( string $ft, string $from, string $to ): array {
    global $wpdb;
    $out = [ 'direct' => [], 'via' => [], 'exits' => [], 'has_landing' => false, 'landing_configured' => false ];
    if ( ! in_array( $ft, [ 'implant', 'aligner' ], true ) ) return $out;

    $s = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $out['landing_configured'] = ! empty( array_filter( (array) ( $s[ ( $ft === 'implant' ? 'imp' : 'alg' ) . '_landing_pages' ] ?? [] ) ) );
    if ( ! cfg_an_has_events() ) return $out;

    $evt   = $wpdb->prefix . 'cfg_events';
    $w     = cfg_an_where( $from, $to );
    $fw    = $wpdb->prepare( 'form_type=%s', $ft );
    /* the aligner's intro click is a 'start' with step_0, so it counts as a step */
    $stepw = $ft === 'aligner' ? "event_type IN ('step','start') AND step_key != ''" : "event_type='step'";
    $land  = "(SELECT DISTINCT session_id FROM {$evt} WHERE {$fw} AND event_type='landing' AND {$w})";
    $order = $ft === 'implant' ? cfg_an_imp_order() : cfg_an_alg_order();

    $landing_cnt = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$evt} WHERE {$fw} AND event_type='landing' AND {$w}" );
    $out['has_landing'] = $landing_cnt > 0;

    foreach ( [ 'direct' => 'NOT IN', 'via' => 'IN' ] as $key => $op ) {
        $by = [];
        foreach ( (array) $wpdb->get_results(
            "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$evt} WHERE {$fw} AND {$stepw} AND {$w}
             AND session_id {$op} {$land} GROUP BY step_key", ARRAY_A ) as $r ) {
            $by[ $r['step_key'] ] = (int) $r['cnt'];
        }
        $view = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$evt} WHERE {$fw} AND event_type='view' AND {$w} AND session_id {$op} {$land}" );
        $comp = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$evt} WHERE {$fw} AND event_type='complete' AND {$w} AND session_id {$op} {$land}" );

        $rows = [];
        if ( $key === 'via' && $landing_cnt > 0 ) $rows[] = [ 'step_key' => '_landing', 'cnt' => $landing_cnt ];
        if ( $view > 0 ) $rows[] = [ 'step_key' => '_view', 'cnt' => $view ];
        foreach ( $order as $k ) $rows[] = [ 'step_key' => $k, 'cnt' => $by[ $k ] ?? 0 ];
        if ( $comp > 0 ) $rows[] = [ 'step_key' => '_complete', 'cnt' => $comp ];
        $out[ $key ] = $rows;
    }

    $by = [];
    foreach ( (array) $wpdb->get_results(
        "SELECT step_key, COUNT(*) AS drop_offs FROM (
            SELECT SUBSTRING_INDEX(GROUP_CONCAT(step_key ORDER BY created_at DESC SEPARATOR '|'),'|',1) AS step_key
            FROM {$evt} WHERE {$fw} AND {$stepw} AND {$w}
            AND session_id NOT IN (SELECT DISTINCT session_id FROM {$evt} WHERE {$fw} AND event_type='complete' AND {$w})
            GROUP BY session_id) last_steps GROUP BY step_key", ARRAY_A ) as $r ) {
        $by[ $r['step_key'] ] = (int) $r['drop_offs'];
    }
    foreach ( $order as $k ) $out['exits'][] = [ 'step_key' => $k, 'drop_offs' => $by[ $k ] ?? 0 ];
    return $out;
}

/* ═══════════════════════════════════════════════════════════════
   Before / after maths (shared with the change history).
   ═══════════════════════════════════════════════════════════════ */

/** Headline funnel steps for the compare table, per form. */
function cfg_an_steps( string $form ): array {
    if ( $form === 'implant' ) {
        return [ 'router' => 'Chose what to replace (path selection)', 'lead' => 'Reached the contact / lead form' ];
    }
    if ( $form === 'aligner' ) {
        $out = [];
        foreach ( cfg_aligner_get() as $i => $step ) {
            if ( $i === 0 ) continue; /* the intro is the page itself */
            $key = ( $step['field_key'] ?? '' ) ?: ( 'step_' . $i );
            $out[ $key ] = mb_strimwidth( (string) ( $step['question'] ?? $step['title'] ?? ( 'Step ' . ( $i + 1 ) ) ), 0, 60, '…' );
        }
        return $out;
    }
    return [];
}

/**
 * Every figure for one date window (inclusive) for one form or all three.
 * submitted comes from the entries table, the source of truth.
 */
function cfg_an_metrics( string $from, string $to, string $form = '', array $exclude_days = [] ): array {
    global $wpdb;
    $en = $wpdb->prefix . 'cfg_entries';
    $w  = cfg_an_where( $from, $to, $exclude_days );
    $mf = cfg_an_metric_filter( $form );

    $out = [
        'from' => $from, 'to' => $to, 'days' => cfg_an_days( $from, $to ),
        'views' => 0, 'starts' => 0, 'steps' => [], 'submitted' => 0, 'conv' => 0.0, 'conv_start' => 0.0,
        'has_ev' => cfg_an_has_events(), 'form' => $form,
    ];
    $out['submitted'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$en} WHERE {$w} AND {$mf}" );

    if ( $out['has_ev'] ) {
        $evt = $wpdb->prefix . 'cfg_events';
        $out['views']  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT form_type, session_id) FROM {$evt} WHERE event_type='view'  AND {$w} AND {$mf}" );
        $out['starts'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT form_type, session_id) FROM {$evt} WHERE event_type='start' AND {$w} AND {$mf}" );
        if ( $form !== '' && cfg_an_steps( $form ) ) {
            $stepw = $form === 'aligner' ? "event_type IN ('step','start')" : "event_type='step'";
            foreach ( (array) $wpdb->get_results(
                "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$evt} WHERE {$stepw} AND {$w} AND {$mf} AND step_key<>'' GROUP BY step_key", ARRAY_A ) as $r ) {
                $out['steps'][ $r['step_key'] ] = (int) $r['cnt'];
            }
        }
    }
    $out['conv']       = $out['views']  > 0 ? round( $out['submitted'] / $out['views'] * 100, 1 ) : 0.0;
    /* started → lead: the rate the screen calls conversion (fills ÷ entries) */
    $out['conv_start'] = $out['starts'] > 0 ? round( min( $out['submitted'], $out['starts'] ) / $out['starts'] * 100, 1 ) : 0.0;
    return $out;
}

/** The compare funnel as rows, with step-to-step conversion. */
function cfg_an_funnel_rows( array $m ): array {
    $form = (string) ( $m['form'] ?? '' );
    $view_lbl = [ '' => 'Reached a form page', 'contact' => 'Page loaded (reached the contact form)',
                  'aligner' => 'Reached the aligner quiz page', 'implant' => 'Reached the implant estimator page' ][ $form ] ?? 'Reached the form page';
    $rows = [
        [ 'key' => 'views',  'lbl' => $view_lbl,                               'cnt' => $m['views'] ],
        [ 'key' => 'starts', 'lbl' => 'Started the form (first interaction)', 'cnt' => $m['starts'] ],
    ];
    foreach ( cfg_an_steps( $form ) as $key => $lbl ) {
        $rows[] = [ 'key' => $key, 'lbl' => $lbl, 'cnt' => $m['steps'][ $key ] ?? 0 ];
    }
    $rows[] = [ 'key' => 'submitted', 'lbl' => 'Submitted form (became a lead)', 'cnt' => $m['submitted'] ];

    $top = (int) ( $rows[0]['cnt'] ?? 0 );
    $worst = -1; $worst_lost = 0;
    foreach ( $rows as $i => $row ) {
        $cnt  = (int) $row['cnt'];
        $prev = $i === 0 ? $cnt : (int) $rows[ $i - 1 ]['cnt'];
        $rows[ $i ]['of_prev'] = $prev > 0 ? (int) min( 100, round( $cnt / $prev * 100 ) ) : 0;
        $rows[ $i ]['of_top']  = $top  > 0 ? (int) min( 100, round( $cnt / $top  * 100 ) ) : 0;
        $rows[ $i ]['lost']    = $i === 0 ? 0 : max( 0, $prev - $cnt );
        if ( $i > 0 && $rows[ $i ]['lost'] > $worst_lost ) { $worst_lost = $rows[ $i ]['lost']; $worst = $i; }
    }
    return [ $rows, $worst ];
}

/**
 * Per-day visits, starts and submissions across a span, in two queries, so
 * every history row's impact badge does not cost its own set of queries.
 * Views and starts are unique sessions per day, consistent on both sides.
 */
function cfg_an_day_series( string $from, string $to, string $form = '' ): array {
    static $cache = [];
    $key = $from . '|' . $to . '|' . $form;
    if ( isset( $cache[ $key ] ) ) return $cache[ $key ];

    global $wpdb;
    $w  = cfg_an_where( $from, $to );
    $mf = cfg_an_metric_filter( $form );
    $out = [];
    $put = function ( $day, $field, $n ) use ( &$out ) {
        if ( ! isset( $out[ $day ] ) ) $out[ $day ] = [ 'views' => 0, 'starts' => 0, 'submitted' => 0 ];
        $out[ $day ][ $field ] = (int) $n;
    };
    if ( cfg_an_has_events() ) {
        $evt = $wpdb->prefix . 'cfg_events';
        foreach ( (array) $wpdb->get_results(
            "SELECT DATE(created_at) d, event_type e, COUNT(DISTINCT form_type, session_id) c FROM {$evt}
             WHERE {$w} AND {$mf} AND event_type IN ('view','start') GROUP BY DATE(created_at), event_type", ARRAY_A ) as $r ) {
            $put( $r['d'], $r['e'] === 'view' ? 'views' : 'starts', $r['c'] );
        }
    }
    $en = $wpdb->prefix . 'cfg_entries';
    foreach ( (array) $wpdb->get_results(
        "SELECT DATE(created_at) d, COUNT(*) c FROM {$en} WHERE {$w} AND {$mf} GROUP BY DATE(created_at)", ARRAY_A ) as $r ) {
        $put( $r['d'], 'submitted', $r['c'] );
    }
    $cache[ $key ] = $out;
    return $out;
}

/** Sum a day series between two dates, shaped like cfg_an_metrics() output. */
function cfg_an_sum_days( array $series, string $from, string $to ): array {
    $m = [ 'views' => 0, 'starts' => 0, 'submitted' => 0, 'steps' => [], 'conv' => 0.0, 'from' => $from, 'to' => $to, 'missed' => 0 ];
    $cv = 0; $cs = 0; $csub = 0; // the "clean" days used for rates
    foreach ( $series as $day => $row ) {
        if ( $day < $from || $day > $to ) continue;
        /* Every lead is always counted. Only the conversion RATE skips days that have
           leads but no recorded form start (the start wasn't tracked that day). */
        $m['views']     += $row['views'];
        $m['starts']    += $row['starts'];
        $m['submitted'] += $row['submitted'];
        if ( $row['submitted'] > 0 && $row['starts'] === 0 ) { $m['missed']++; continue; }
        $cv += $row['views']; $cs += $row['starts']; $csub += $row['submitted'];
    }
    $m['conv']       = $cv > 0 ? round( min( 100, $csub / $cv * 100 ), 1 ) : 0.0;
    $m['conv_start'] = $cs > 0 ? round( min( $csub, $cs ) / $cs * 100, 1 ) : 0.0;
    return $m;
}

/**
 * Days in a window that have leads but no recorded starts: the signature of
 * the tracker being down. Rates leave these days out; raw totals keep them.
 */
function cfg_an_gap_days( string $from, string $to, string $form = '' ): array {
    $series = cfg_an_day_series( $from, $to, $form );
    $out = [];
    foreach ( $series as $day => $row ) {
        if ( $row['submitted'] > 0 && $row['starts'] === 0 ) $out[] = $day;
    }
    sort( $out );
    /* Only days that actually had leads without a recorded start. Quiet days in
       between are just quiet (low-traffic forms), not a tracking outage. */
    return $out;
}

/** "22 Nov – 4 Dec" style label for a sorted list of days, runs collapsed. */
function cfg_an_gap_label( array $days ): string {
    if ( ! $days ) return '';
    $runs = []; $start = $prev = $days[0];
    foreach ( array_slice( $days, 1 ) as $d ) {
        if ( $d === date( 'Y-m-d', strtotime( $prev . ' +1 day' ) ) ) { $prev = $d; continue; }
        $runs[] = [ $start, $prev ]; $start = $prev = $d;
    }
    $runs[] = [ $start, $prev ];
    return implode( ', ', array_map( fn( $r ) => $r[0] === $r[1]
        ? date( 'j M', strtotime( $r[0] ) )
        : date( 'j M', strtotime( $r[0] ) ) . ' – ' . date( 'j M', strtotime( $r[1] ) ), $runs ) );
}
