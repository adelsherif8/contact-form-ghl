<?php
/**
 * Change history + before/after comparison for the Analytics screen.
 *
 * The history itself lives in Claude Bridge (1.12.5+), shared by every plugin
 * and every Claude chat that touches this site, so the same change shows up
 * wherever it is relevant. This file only reads and writes through the bridge's
 * public helpers and never touches its storage directly.
 *
 * Same UX, wording and verdict maths as AutoShippers Forms 1.0.59.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const CFG_CH_WINDOWS     = [ 7, 14, 30, 90 ];
const CFG_CH_DEFAULT_WIN = 14;
/* Below this there is not enough traffic for a comparison to mean anything. */
const CFG_CH_MIN_VISITS  = 30;
const CFG_CH_MIN_SUBS    = 5;
/* A conversion-rate move smaller than this is noise, not a result. */
const CFG_CH_NOISE       = 0.10;
/* Visits moving this much, while submissions barely move, means the traffic
   changed — not the form. The conversion rate then moves on its own. */
const CFG_CH_TRAFFIC_SHIFT = 0.40;
const CFG_CH_SUBS_STEADY   = 0.15;

function cfg_ch_available(): bool {
    return function_exists( 'cb_get_changes' ) && function_exists( 'cb_log_change' ) && function_exists( 'cb_delete_change' );
}

/** Newest first. Returns [] when the bridge is missing, never an error. */
function cfg_ch_list( array $args = [] ): array {
    if ( ! function_exists( 'cb_get_changes' ) ) return [];
    try {
        $rows = cb_get_changes( $args );
    } catch ( \Throwable $e ) {
        return [];
    }
    if ( is_wp_error( $rows ) || ! is_array( $rows ) ) return [];
    $rows = array_values( array_filter( $rows, 'is_array' ) );
    foreach ( $rows as &$r ) {
        $r += [ 'id' => '', 'date' => '', 'form' => '', 'type' => 'website', 'title' => '', 'before' => '', 'after' => '',
                'details' => '', 'pages' => [], 'source' => '', 'added_by' => '' ];
        $r['pages'] = array_values( array_filter( (array) $r['pages'], 'is_string' ) );
        foreach ( [ 'id', 'date', 'form', 'type', 'title', 'before', 'after', 'details', 'source', 'added_by' ] as $k ) $r[ $k ] = (string) $r[ $k ];
    }
    unset( $r );
    usort( $rows, static fn( $a, $b ) => strcmp( $b['date'], $a['date'] ) );
    return $rows;
}

function cfg_ch_get( string $id ): ?array {
    foreach ( cfg_ch_list() as $row ) {
        if ( $row['id'] === $id ) return $row;
    }
    return null;
}

/* ── Labels ── */
function cfg_ch_type_label( string $type ): string {
    return [ 'form' => 'Form', 'landing' => 'Landing page', 'website' => 'Website' ][ $type ] ?? ucfirst( $type ?: 'Website' );
}

function cfg_ch_form_label( string $form ): string {
    return cfg_an_form_labels()[ $form ] ?? $form;
}

/* ── Before / after ───────────────────────────────────────────
   Equal windows either side of the change, never counting the change day
   itself: that day is half old and half new. When the change is too recent
   for the full window, both sides shrink together so like is compared with
   like, and the screen says how many days it actually had. */
function cfg_ch_windows( string $change_date, int $win, string $today = '' ): array {
    $today = $today ?: current_time( 'Y-m-d' );
    $day   = substr( $change_date, 0, 10 );

    /* Full days only: the after window ends yesterday, because today isn't over yet. */
    $days_after = max( 0, (int) floor( ( strtotime( $today ) - strtotime( $day ) ) / 86400 ) - 1 );
    $actual     = max( 0, min( $win, $days_after ) );

    return [
        'win'        => $win,
        'actual'     => $actual,
        'days_after' => $days_after,
        'partial'    => $actual < $win,
        'change_day' => $day,
        'before'     => [
            date( 'Y-m-d', strtotime( $day . ' -' . max( 1, $actual ) . ' days' ) ),
            date( 'Y-m-d', strtotime( $day . ' -1 day' ) ),
        ],
        'after'      => [
            date( 'Y-m-d', strtotime( $day . ' +1 day' ) ),
            date( 'Y-m-d', strtotime( $day . ' +' . max( 1, $actual ) . ' days' ) ),
        ],
    ];
}

/** Percentage change from $a to $b, or null when there is no baseline. */
function cfg_ch_delta( float $a, float $b ): ?float {
    if ( $a == 0.0 ) return $b == 0.0 ? 0.0 : null;
    return round( ( $b - $a ) / $a * 100, 1 );
}

/**
 * The verdict, judged on conversion rate (started → lead).
 * Returns [ key, label, tone, why, plain ] — tone drives colour, and every
 * tone is also spelled out in words so colour is never the only signal.
 */
function cfg_ch_verdict( array $before, array $after, array $w ): array {
    $dv = cfg_ch_delta( (float) $before['views'],     (float) $after['views'] );
    $ds = cfg_ch_delta( (float) $before['submitted'], (float) $after['submitted'] );
    $rb = (float) ( $before['conv_start'] ?? $before['conv'] );
    $ra = (float) ( $after['conv_start']  ?? $after['conv'] );
    $d  = cfg_ch_delta( $rb, $ra );
    $pts = round( $ra - $rb, 1 );

    $plain = sprintf(
        'Before: %s started the form and %s sent it. After: %s started and %s sent it.',
        number_format( $before['starts'] ?? 0 ), number_format( $before['submitted'] ),
        number_format( $after['starts'] ?? 0 ),  number_format( $after['submitted'] )
    );

    if ( $w['actual'] < 3 ) {
        return [ 'early', 'Too early', 'muted', 'Less than 3 days since the change.', $plain ];
    }

    /* Submissions without a single recorded visit means visit tracking was
       down for that stretch, not that the form converted perfectly. */
    if ( ( $before['views'] === 0 && $before['submitted'] > 0 ) || ( $after['views'] === 0 && $after['submitted'] > 0 ) ) {
        $which = $after['views'] === 0 ? 'after' : 'before';
        return [ 'nodata', 'Cannot compare', 'muted',
            'Visits were not recorded in the ' . $which . ' window, so there is no conversion rate to compare.',
            $plain . ' Submissions are counted from the entries table, which is why they survived.' ];
    }

    /* Days the tracker missed are already left out. If they were most of a
       window, what remains is too small a slice of it to judge from. */
    $mb = isset( $before['missed_days'] ) ? count( $before['missed_days'] ) : (int) ( $before['missed'] ?? 0 );
    $ma = isset( $after['missed_days'] )  ? count( $after['missed_days'] )  : (int) ( $after['missed'] ?? 0 );
    if ( $w['actual'] > 0 && ( $mb * 2 > $w['actual'] || $ma * 2 > $w['actual'] ) ) {
        $side = $ma * 2 > $w['actual'] ? 'after' : 'before';
        return [ 'thin', 'Not enough data', 'muted',
            sprintf( 'In the %s window, %d of %d days had leads but no recorded form start, so the conversion rate can\'t be judged. The lead counts are still complete.',
                $side, $side === 'after' ? $ma : $mb, $w['actual'] ),
            $plain ];
    }

    $thin = $before['views'] < CFG_CH_MIN_VISITS || $after['views'] < CFG_CH_MIN_VISITS
         || $before['submitted'] < CFG_CH_MIN_SUBS || $after['submitted'] < CFG_CH_MIN_SUBS;
    if ( $thin ) {
        return [ 'thin', 'Not enough data', 'muted',
            sprintf( 'Needs at least %d visits and %d submissions in both windows.', CFG_CH_MIN_VISITS, CFG_CH_MIN_SUBS ),
            $plain ];
    }
    if ( $d === null ) {
        return [ 'thin', 'Not enough data', 'muted', 'No conversions before the change to compare against.', $plain ];
    }

    /* Visits halved while submissions held reads as a "doubled" rate. It is a
       traffic story, and the form cannot be judged from it. */
    if ( $dv !== null && abs( $dv ) >= CFG_CH_TRAFFIC_SHIFT * 100
         && ( $ds === null || abs( $ds ) < CFG_CH_SUBS_STEADY * 100 ) ) {
        return [ 'traffic', 'Traffic changed, not the form', 'muted',
            sprintf( 'Visits %+.1f%% while submissions only moved %+.1f%%.', $dv, $ds ?? 0 ),
            sprintf( 'Visits moved a lot while leads barely did, so any change in the rate comes from traffic, not from the form. %s', $plain ) ];
    }

    $line = sprintf( 'Conversion %s%% → %s%% (%+.1f points).', number_format( $rb, 1 ), number_format( $ra, 1 ), $pts );
    if ( abs( $d ) < CFG_CH_NOISE * 100 ) {
        return [ 'flat', 'No clear change', 'flat', $line . ' Too small to call — inside normal week-to-week movement.', $plain ];
    }
    return $d > 0
        ? [ 'up',   'Improved', 'good', $line, $plain ]
        : [ 'down', 'Declined', 'bad',  $line, $plain ];
}

/** Everything the compare view needs for one change. */
function cfg_ch_compare( array $change, int $win, string $form = '' ): array {
    $w      = cfg_ch_windows( (string) $change['date'], $win );
    /* Days the tracker missed are left out of each window, so a rate never
       divides complete leads by incomplete visits. */
    $gap_b  = cfg_an_gap_days( $w['before'][0], $w['before'][1], $form );
    $gap_a  = cfg_an_gap_days( $w['after'][0],  $w['after'][1],  $form );
    $before = cfg_an_metrics( $w['before'][0], $w['before'][1], $form );
    $after  = cfg_an_metrics( $w['after'][0],  $w['after'][1],  $form );
    /* Every lead stays counted. Only the conversion rates leave out days where a lead
       arrived but no form start was recorded, so a rate can't exceed what really happened. */
    foreach ( [ [ &$before, $w['before'], $gap_b ], [ &$after, $w['after'], $gap_a ] ] as $x ) {
        if ( ! $x[2] ) continue;
        $clean = cfg_an_metrics( $x[1][0], $x[1][1], $form, $x[2] );
        $x[0]['conv']       = $clean['conv'];
        $x[0]['conv_start'] = $clean['conv_start'];
        $x[0]['untracked_leads'] = max( 0, (int) $x[0]['submitted'] - (int) $clean['submitted'] );
    }
    unset( $x );
    $before['missed_days'] = $gap_b;
    $after['missed_days']  = $gap_a;

    /* Another change inside either window muddies the result — say so. */
    $overlap = [];
    foreach ( cfg_ch_list( $form !== '' ? [ 'form' => $form ] : [] ) as $other ) {
        if ( $other['id'] === (string) $change['id'] ) continue;
        $d = substr( $other['date'], 0, 10 );
        if ( ( $d >= $w['before'][0] && $d <= $w['before'][1] ) || ( $d >= $w['after'][0] && $d <= $w['after'][1] ) ) {
            $overlap[] = $other;
        }
    }
    return [
        'change'  => $change,
        'windows' => $w,
        'before'  => $before,
        'after'   => $after,
        'verdict' => cfg_ch_verdict( $before, $after, $w ),
        'overlap' => $overlap,
        'form'    => $form,
    ];
}

/** The 14-day verdict shown as each row's impact badge. */
function cfg_ch_impact( array $change, string $form = '' ): array {
    $w = cfg_ch_windows( (string) $change['date'], CFG_CH_DEFAULT_WIN );
    if ( $w['actual'] < 3 ) return [ 'early', 'Too early', 'muted', '' ];
    $series = cfg_an_day_series( $w['before'][0], $w['after'][1], $form );
    return cfg_ch_verdict(
        cfg_an_sum_days( $series, $w['before'][0], $w['before'][1] ),
        cfg_an_sum_days( $series, $w['after'][0],  $w['after'][1] ),
        $w
    );
}

/* ── URLs: everything the screen needs to come back to the same view ── */
function cfg_ch_state_keys(): array {
    return [ 'cfg_an_range', 'cfg_an_from', 'cfg_an_to', 'cfg_an_form' ];
}

function cfg_an_base_url( array $range, string $form ): string {
    $url = admin_url( 'admin.php?page=' . CFG_SLUG . '&cfg_tab=analytics' );
    $url = add_query_arg( 'cfg_an_range', $range['preset'], $url );
    if ( $range['preset'] === 'custom' ) {
        $url = add_query_arg( [ 'cfg_an_from' => $range['from'], 'cfg_an_to' => $range['to'] ], $url );
    }
    if ( $form !== '' ) $url = add_query_arg( 'cfg_an_form', $form, $url );
    return $url;
}

/* ── Add / edit / delete, from the Analytics screen ── */
add_action( 'admin_post_cfg_ch_save',   'cfg_ch_handle_save' );
add_action( 'admin_post_cfg_ch_delete', 'cfg_ch_handle_delete' );

function cfg_ch_back_url( string $notice = '' ): string {
    $url = admin_url( 'admin.php?page=' . CFG_SLUG . '&cfg_tab=analytics' );
    foreach ( cfg_ch_state_keys() as $k ) {
        if ( ! empty( $_POST[ $k ] ) ) $url = add_query_arg( $k, sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), $url );
    }
    if ( $notice !== '' ) $url = add_query_arg( 'cfg_ch_msg', $notice, $url );
    return $url . '#cfg-change-history';
}

function cfg_ch_handle_save(): void {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
    check_admin_referer( 'cfg_ch_save' );
    if ( ! cfg_ch_available() ) {
        wp_safe_redirect( cfg_ch_back_url( 'nobridge' ) );
        exit;
    }

    $pages = array_values( array_filter( array_map( 'trim', explode( "\n", (string) wp_unslash( $_POST['pages'] ?? '' ) ) ) ) );
    $form  = sanitize_key( $_POST['form'] ?? '' );
    $entry = [
        'date'    => str_replace( 'T', ' ', sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ) ),
        'form'    => in_array( $form, cfg_an_forms(), true ) ? $form : '',
        'type'    => sanitize_key( $_POST['type'] ?? 'form' ),
        'title'   => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
        'before'  => sanitize_textarea_field( wp_unslash( $_POST['before'] ?? '' ) ),
        'after'   => sanitize_textarea_field( wp_unslash( $_POST['after'] ?? '' ) ),
        'details' => sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) ),
        'pages'   => $pages,
        'source'  => 'manual',
    ];
    $user = wp_get_current_user();
    if ( $user && $user->exists() ) $entry['added_by'] = $user->display_name;
    $id = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
    if ( $id !== '' ) $entry['id'] = $id;          /* same id = edit in place */

    /* The bridge treats the same title on the same day for the same form as
       the change already logged, and keeps the first one. Say so rather than
       reporting an add that did not happen. */
    try {
        $existing = wp_list_pluck( cfg_ch_list(), 'id' );
        $res      = cb_log_change( $entry );
        if ( is_wp_error( $res ) || ! is_array( $res ) )             $msg = 'error';
        elseif ( $id !== '' )                                         $msg = 'updated';
        elseif ( in_array( $res['id'] ?? '', $existing, true ) )      $msg = 'duplicate';
        else                                                          $msg = 'added';
    } catch ( \Throwable $e ) {
        $msg = 'error';
    }

    wp_safe_redirect( cfg_ch_back_url( $msg ) );
    exit;
}

function cfg_ch_handle_delete(): void {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
    check_admin_referer( 'cfg_ch_delete' );
    if ( cfg_ch_available() ) {
        try { cb_delete_change( sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) ) ); } catch ( \Throwable $e ) {}
    }
    wp_safe_redirect( cfg_ch_back_url( 'deleted' ) );
    exit;
}

/* ═══════════════════════════════════════════════════════════════
   RENDERING
   Badges carry a word as well as a colour, rows expand with <details> so
   they work from the keyboard, and every control has a real label.
   ═══════════════════════════════════════════════════════════════ */

function cfg_ch_badge( array $v ): string {
    return sprintf(
        '<span class="cfg-ch-badge tone-%s" title="%s">%s</span>',
        esc_attr( $v[2] ), esc_attr( $v[3] ?? '' ), esc_html( $v[1] )
    );
}

/** One number, before vs after, with the direction spelled out. */
function cfg_ch_stat( string $label, $before, $after, bool $is_pct = false, bool $hero = false ): string {
    /* A rate moves in points (23% → 26% is +3 points), a count in percent. */
    $d   = $is_pct ? round( (float) $after - (float) $before, 1 ) : cfg_ch_delta( (float) $before, (float) $after );
    $fmt = fn( $n ) => $is_pct ? number_format( (float) $n, 1 ) . '%' : number_format( (int) $n );
    if ( $d === null )      { $arrow = '–'; $tone = 'flat'; $word = 'no baseline'; }
    elseif ( $d > 0 )       { $arrow = '▲'; $tone = 'good'; $word = 'up';   }
    elseif ( $d < 0 )       { $arrow = '▼'; $tone = 'bad';  $word = 'down'; }
    else                    { $arrow = '–'; $tone = 'flat'; $word = 'unchanged'; }

    $unit = $is_pct ? sprintf( '%+.1f points', (float) $d ) : sprintf( '%+.1f%% %s', (float) $d, $word );
    return '<div class="cfg-ch-stat' . ( $hero ? ' hero' : '' ) . '">'
        . '<div class="lbl">' . esc_html( $label ) . '</div>'
        . '<div class="nums"><span class="b">' . esc_html( $fmt( $before ) ) . '</span>'
        . '<span class="arrow" aria-hidden="true">→</span>'
        . '<span class="a">' . esc_html( $fmt( $after ) ) . '</span></div>'
        . '<div class="delta tone-' . esc_attr( $tone ) . '">'
        . '<span aria-hidden="true">' . $arrow . '</span> '
        . esc_html( $d === null ? 'no baseline' : $unit )
        . '</div></div>';
}

/** The compare panel: verdict, headline numbers and the funnel, before vs after. */
function cfg_ch_render_compare( array $cmp, string $base_url, array $range = [] ): void {
    $c = $cmp['change']; $w = $cmp['windows']; $b = $cmp['before']; $a = $cmp['after']; $v = $cmp['verdict'];
    [ $rows_b ] = cfg_an_funnel_rows( $b );
    [ $rows_a ] = cfg_an_funnel_rows( $a );
    $off = remove_query_arg( [ 'cfg_an_cmp', 'cfg_an_win' ], $base_url );
    $who = $cmp['form'] !== '' ? cfg_ch_form_label( $cmp['form'] ) : 'all forms';
    ?>
    <div class="cfg-an-card cfg-ch-compare" id="cfg-ch-compare">
        <div class="cfg-ch-cmp-head">
            <div>
                <div class="cfg-ch-cmp-title">Before / after — <?= esc_html( $c['title'] ) ?></div>
                <div class="cfg-ch-cmp-sub">
                    <?= esc_html( ucfirst( $who ) ) ?>. Changed <?= esc_html( mysql2date( 'j M Y', $c['date'] ) ) ?>.
                    <?= esc_html( $w['actual'] ) ?> days before (<?= esc_html( $w['before'][0] ) ?> → <?= esc_html( $w['before'][1] ) ?>)
                    vs <?= esc_html( $w['actual'] ) ?> days after (<?= esc_html( $w['after'][0] ) ?> → <?= esc_html( $w['after'][1] ) ?>).
                    <?php if ( $w['partial'] ): ?>
                        <strong><?= esc_html( $w['actual'] ) ?> days after so far</strong> — the window shrinks on both sides to stay fair.
                    <?php endif; ?>
                    Every chart below now shows before vs after.
                </div>
            </div>
            <div class="cfg-ch-cmp-actions">
                <span class="cfg-ch-winpick" role="group" aria-label="Comparison window">
                    <?php foreach ( CFG_CH_WINDOWS as $n ):
                        $url = add_query_arg( [ 'cfg_an_cmp' => $c['id'], 'cfg_an_win' => $n ], $base_url ); ?>
                        <a href="<?= esc_url( $url ) ?>#cfg-change-history" data-cfg-an class="<?= $w['win'] === $n ? 'active' : '' ?>"
                           <?= $w['win'] === $n ? 'aria-current="true"' : '' ?>><?= (int) $n ?>d</a>
                    <?php endforeach; ?>
                </span>
                <a class="button" data-cfg-an href="<?= esc_url( $off ) ?>#cfg-change-history">Exit compare</a>
            </div>
        </div>

        <div class="cfg-ch-verdict tone-<?= esc_attr( $v[2] ) ?>">
            <strong><?= esc_html( $v[1] ) ?></strong>
            <span><?= esc_html( $v[3] ) ?></span>
        </div>
        <?php if ( ! empty( $v[4] ) ): ?>
            <p class="cfg-ch-plain"><?= esc_html( $v[4] ) ?></p>
        <?php endif; ?>
        <?php
        /* Say plainly what is being compared, so a short window is never read as "submissions went missing". */
        $fmt = fn( $d ) => date( 'j M', strtotime( $d ) );
        $in_range = null;
        if ( ! empty( $range['from'] ) && ! empty( $range['to'] ) && function_exists( 'cfg_an_metrics' ) ) {
            $rm = cfg_an_metrics( $range['from'], $range['to'], $cmp['form'] );
            $in_range = (int) $rm['submitted'];
        }
        ?>
        <div class="cfg-ch-explain" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:10px 14px;margin:10px 0;font-size:13px;color:#334155;line-height:1.5;">
            <?php if ( (int) $w['actual'] === 0 ): ?>
                <strong>Nothing to compare yet.</strong> This change was made on <?= esc_html( $fmt( $w['change_day'] ) ) ?>, so there are no full days after it.
                The comparison becomes useful from <?= esc_html( date( 'j M', strtotime( $w['change_day'] . ' +4 days' ) ) ) ?>; pick an older change to see a result now.
            <?php else: ?>
                Comparing only <strong><?= esc_html( $fmt( $w['before'][0] ) ) ?>–<?= esc_html( $fmt( $w['before'][1] ) ) ?></strong> (before)
                with <strong><?= esc_html( $fmt( $w['after'][0] ) ) ?>–<?= esc_html( $fmt( $w['after'][1] ) ) ?></strong> (after), <?= (int) $w['actual'] ?> days each, not your whole date range.
                Leads in these windows: <strong><?= (int) $b['submitted'] ?></strong> before and <strong><?= (int) $a['submitted'] ?></strong> after<?php if ( null !== $in_range ): ?>,
                out of <strong><?= (int) $in_range ?></strong> in <?= esc_html( $range['label'] ?? 'the selected range' ) ?><?php endif; ?>.
                <?php if ( (int) $b['submitted'] + (int) $a['submitted'] < 5 ): ?>
                    <?php if ( (int) ( $w['days_after'] ?? 0 ) > (int) $w['win'] ): ?> Too few leads to judge: try a longer window (30d or 90d) above.
                    <?php else: ?> Too few leads to judge yet: only <?= (int) $w['actual'] ?> full days have passed since this change, so check back later.<?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ( (int) $w['actual'] === 0 ): ?>
        </div>
        <?php return; endif; ?>

        <?php
        $mb = $b['missed_days'] ?? []; $ma = $a['missed_days'] ?? [];
        if ( $mb || $ma ):
            $bits = [];
            if ( $mb ) $bits[] = count( $mb ) . ' from the before window (' . cfg_an_gap_label( $mb ) . ')';
            if ( $ma ) $bits[] = count( $ma ) . ' from the after window (' . cfg_an_gap_label( $ma ) . ')';
        ?>
            <div class="cfg-ch-warn"><strong>Some days are left out of the conversion rates only.</strong>
                A lead came in but nobody was recorded starting the form on <?= esc_html( implode( ' and ', $bits ) ) ?>.
                Those leads are still counted in every number above; they are only skipped when working out the percentages, so a rate is never inflated.</div>
        <?php endif; ?>

        <?php if ( $cmp['overlap'] ) : ?>
            <div class="cfg-ch-warn">
                <strong>Another change happened in this window:</strong>
                <?= esc_html( implode( '; ', array_map( fn( $o ) => $o['title'] . ' (' . mysql2date( 'j M', $o['date'] ) . ')', $cmp['overlap'] ) ) ) ?>
            </div>
        <?php endif; ?>

        <div class="cfg-ch-stats">
            <?= cfg_ch_stat( 'Conversion · started → lead', $b['conv_start'], $a['conv_start'], true, true ) ?>
            <?= cfg_ch_stat( 'Visit → lead', $b['conv'], $a['conv'], true ) ?>
            <?= cfg_ch_stat( 'Started the form', $b['starts'], $a['starts'] ) ?>
            <?= cfg_ch_stat( 'Leads', $b['submitted'], $a['submitted'] ) ?>
        </div>

        <table class="cfg-ch-funnel">
            <caption class="screen-reader-text">Each step's conversion before and after the change</caption>
            <thead>
                <tr>
                    <th scope="col">Step</th>
                    <th scope="col">Before<span class="sub">people · % carried on</span></th>
                    <th scope="col">After<span class="sub">people · % carried on</span></th>
                    <th scope="col">Change<span class="sub">in % carried on</span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $rows_b as $i => $row ):
                $rb = $row; $ra = $rows_a[ $i ] ?? [ 'cnt' => 0, 'of_prev' => 0 ];
                if ( $i === 0 ) {
                    $dv   = cfg_ch_delta( (float) $rb['cnt'], (float) $ra['cnt'] );
                    $cell = $dv === null ? '—' : sprintf( '%+.1f%% visitors', $dv );
                    $tone = 'flat';
                } else {
                    $pt   = (int) $ra['of_prev'] - (int) $rb['of_prev'];
                    $cell = sprintf( '%+d points', $pt );
                    $tone = abs( $pt ) < 3 ? 'flat' : ( $pt > 0 ? 'good' : 'bad' );
                }
            ?>
                <tr>
                    <th scope="row"><?= esc_html( $row['lbl'] ) ?></th>
                    <td><?= number_format( (int) $rb['cnt'] ) ?><?= $i ? ' · <b>' . (int) $rb['of_prev'] . '%</b>' : '' ?></td>
                    <td><?= number_format( (int) $ra['cnt'] ) ?><?= $i ? ' · <b>' . (int) $ra['of_prev'] . '%</b>' : '' ?></td>
                    <td class="tone-<?= esc_attr( $tone ) ?>"><?= esc_html( $cell ) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <p class="cfg-ch-caveat">
            Compares the same number of days before and after. Ad spend, seasonality and other changes
            can also move the numbers, so treat it as a signal, not proof.
        </p>
    </div>
    <?php
}

/** The history list, with add / edit / delete. */
function cfg_ch_render_section( array $range, string $form, string $base_url, string $cmp_id = '' ): void {
    ?>
    <div class="cfg-an-card cfg-an-full" id="cfg-change-history">
        <div class="cfg-ch-head">
            <div>
                <div style="font-size:15px;font-weight:700;color:#1d2327;">Change History<?= $form !== '' ? ' — ' . esc_html( cfg_ch_form_label( $form ) ) : '' ?></div>
                <div style="font-size:11.5px;color:#9ca3af;">What changed on the site<?= $form !== '' ? ' and in this form' : '' ?>, and what it did to the numbers. Shared with the dashboard and with Claude.</div>
                <details class="cfg-ch-help">
                    <summary>What the tags mean, and how this list fills itself</summary>
                    <div>
                        <p><b>The coloured tag</b> on each change compares conversion — people who started the form and sent it — in the 14 days before that change against the 14 days after it<?= $form !== '' ? ', for ' . esc_html( cfg_ch_form_label( $form ) ) : ', for all three forms together' ?>. The change day itself isn't counted.</p>
                        <ul>
                            <li><span class="cfg-ch-badge tone-good">Improved</span> conversion rose by more than a tenth (e.g. 30% → 34%)</li>
                            <li><span class="cfg-ch-badge tone-bad">Declined</span> conversion fell by more than a tenth</li>
                            <li><span class="cfg-ch-badge tone-flat">No clear change</span> it moved less than that — normal week-to-week noise</li>
                            <li><span class="cfg-ch-badge tone-muted">Traffic changed, not the form</span> visits jumped or dropped while leads held steady, so the form can't be judged</li>
                            <li><span class="cfg-ch-badge tone-muted">Not enough data</span> fewer than 30 visits or 5 leads on one side</li>
                            <li><span class="cfg-ch-badge tone-muted">Too early</span> less than 3 days since the change</li>
                            <li><span class="cfg-ch-badge tone-muted">Cannot compare</span> visits weren't recorded in one of the windows</li>
                        </ul>
                        <p>Hover a tag for the exact numbers. Press <b>Compare before / after</b> on any change for the full breakdown, and to try 7, 30 or 90 days instead of 14.</p>
                        <p><b>It fills itself.</b> Saving this plugin's settings — a question, an option, a heading or any other field — logs the change automatically, and every change Claude makes to the site is logged too. Use <b>Add a change</b> for anything done elsewhere: an ad campaign starting, a price change, a page someone edited by hand.</p>
                    </div>
                </details>
            </div>
            <?php if ( cfg_ch_available() ): ?>
                <button type="button" class="button button-primary cfg-ch-toggle-add" aria-expanded="false" aria-controls="cfg-ch-add-form">Add a change</button>
            <?php endif; ?>
        </div>

        <?php if ( ! cfg_ch_available() ): ?>
            <div class="cfg-ch-warn" style="margin-top:12px">Change history needs Claude Bridge 1.12.5</div>
            </div>
            <?php return; ?>
        <?php endif; ?>

        <?php
        $msg  = sanitize_key( $_GET['cfg_ch_msg'] ?? '' );
        $msgs = [ 'added' => 'Change added.', 'updated' => 'Change updated.', 'deleted' => 'Change deleted.',
                  'duplicate' => 'That change was already logged for the same day, so nothing was added. Edit the existing entry instead.',
                  'error' => 'That change could not be saved — check the date and title.',
                  'nobridge' => 'Change history needs Claude Bridge 1.12.5' ];
        $tone = in_array( $msg, [ 'error', 'nobridge' ], true ) ? 'error' : ( $msg === 'duplicate' ? 'warning' : 'success' );
        if ( isset( $msgs[ $msg ] ) ) : ?>
            <div class="notice notice-<?= esc_attr( $tone ) ?> inline" style="margin:12px 0 0"><p><?= esc_html( $msgs[ $msg ] ) ?></p></div>
        <?php endif; ?>

        <?php cfg_ch_render_form( 'cfg-ch-add-form', [], $range, $form ); ?>

        <?php
        $changes = cfg_ch_list( $form !== '' ? [ 'form' => $form ] : [] );
        if ( ! $changes ) : ?>
            <p style="font-size:13px;color:#6b7280;margin:14px 0 0">
                Nothing logged yet. Add a change here, and anything Claude changes on the site appears automatically.
            </p>
        <?php else: ?>
        <div class="cfg-ch-list">
            <?php foreach ( $changes as $c ):
                $impact  = cfg_ch_impact( $c, ( $form === '' && in_array( (string) $c['form'], cfg_an_forms(), true ) ) ? (string) $c['form'] : $form );
                $cmp_url = add_query_arg( [ 'cfg_an_cmp' => $c['id'], 'cfg_an_win' => CFG_CH_DEFAULT_WIN ], $base_url );
                $is_cmp  = $cmp_id === $c['id'];
                $where   = $c['form'] !== '' ? cfg_ch_form_label( $c['form'] ) : ( $c['pages'] ? implode( ', ', $c['pages'] ) : 'Whole site' );
            ?>
            <details class="cfg-ch-row <?= $is_cmp ? 'is-comparing' : '' ?>" <?= $is_cmp ? 'open' : '' ?>>
                <summary>
                    <span class="date"><?= esc_html( mysql2date( 'j M Y', $c['date'] ) ) ?></span>
                    <span class="title"><?= esc_html( $c['title'] ) ?></span>
                    <span class="where" title="<?= esc_attr( $where ) ?>"><?= esc_html( $where ) ?></span>
                    <span class="cfg-ch-badge type"><?= esc_html( cfg_ch_type_label( $c['type'] ) ) ?></span>
                    <?= cfg_ch_badge( $impact ) ?>
                </summary>
                <div class="cfg-ch-body">
                    <?php if ( $c['before'] !== '' || $c['after'] !== '' ): ?>
                    <div class="cfg-ch-ba">
                        <div><span class="k">Before</span><p><?= esc_html( $c['before'] !== '' ? $c['before'] : '—' ) ?></p></div>
                        <div><span class="k">After</span><p><?= esc_html( $c['after'] !== '' ? $c['after'] : '—' ) ?></p></div>
                    </div>
                    <?php endif; ?>
                    <?php if ( $c['details'] !== '' ): ?><p class="cfg-ch-det"><?= esc_html( $c['details'] ) ?></p><?php endif; ?>
                    <p class="cfg-ch-meta">
                        <?= $c['pages'] ? 'Pages: ' . esc_html( implode( ', ', $c['pages'] ) ) . ' · ' : '' ?>
                        Source: <?= esc_html( $c['source'] ) ?><?= $c['added_by'] !== '' ? ' · by ' . esc_html( $c['added_by'] ) : '' ?>
                    </p>
                    <div class="cfg-ch-rowactions">
                        <?php if ( $is_cmp ): ?>
                            <a class="button button-secondary" data-cfg-an href="<?= esc_url( remove_query_arg( [ 'cfg_an_cmp', 'cfg_an_win' ], $base_url ) ) ?>#cfg-change-history">Exit compare</a>
                        <?php else: ?>
                            <a class="button button-secondary" data-cfg-an href="<?= esc_url( $cmp_url ) ?>#cfg-change-history">Compare before / after</a>
                        <?php endif; ?>
                        <button type="button" class="button cfg-ch-toggle-edit" aria-expanded="false" aria-controls="cfg-ch-edit-<?= esc_attr( $c['id'] ) ?>">Edit</button>
                        <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>" onsubmit="return confirm('Delete this change from the history?')">
                            <?php wp_nonce_field( 'cfg_ch_delete' ); ?>
                            <input type="hidden" name="action" value="cfg_ch_delete">
                            <input type="hidden" name="id" value="<?= esc_attr( $c['id'] ) ?>">
                            <?php cfg_ch_state_fields( $range, $form ); ?>
                            <button class="button-link delete">Delete</button>
                        </form>
                    </div>
                    <?php cfg_ch_render_form( 'cfg-ch-edit-' . $c['id'], $c, $range, $form ); ?>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <p class="cfg-ch-caveat">
            Compares the same number of days before and after. Ad spend, seasonality and other changes
            can also move the numbers, so treat it as a signal, not proof.
        </p>
    </div>
    <?php
}

function cfg_ch_state_fields( array $range, string $form ): void {
    ?>
    <input type="hidden" name="cfg_an_range" value="<?= esc_attr( $range['preset'] ) ?>">
    <?php if ( $range['preset'] === 'custom' ): ?>
    <input type="hidden" name="cfg_an_from" value="<?= esc_attr( $range['from'] ) ?>">
    <input type="hidden" name="cfg_an_to" value="<?= esc_attr( $range['to'] ) ?>">
    <?php endif; ?>
    <?php if ( $form !== '' ): ?><input type="hidden" name="cfg_an_form" value="<?= esc_attr( $form ) ?>"><?php endif; ?>
    <?php
}

/** Add / edit form. Empty $c = add. */
function cfg_ch_render_form( string $id, array $c, array $range, string $form ): void {
    $is_edit = ! empty( $c['id'] );
    $forms   = [ '' => 'Whole site / a page' ] + cfg_an_form_labels();
    ?>
    <form class="cfg-ch-form" id="<?= esc_attr( $id ) ?>" hidden method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
        <?php wp_nonce_field( 'cfg_ch_save' ); ?>
        <input type="hidden" name="action" value="cfg_ch_save">
        <?php if ( $is_edit ): ?><input type="hidden" name="id" value="<?= esc_attr( $c['id'] ) ?>"><?php endif; ?>
        <?php cfg_ch_state_fields( $range, $form ); ?>

        <div class="grid">
            <p><label for="<?= esc_attr( $id ) ?>-date">Date and time</label>
               <input type="datetime-local" id="<?= esc_attr( $id ) ?>-date" name="date" required
                      value="<?= esc_attr( $is_edit ? str_replace( ' ', 'T', substr( $c['date'], 0, 16 ) ) : current_time( 'Y-m-d\TH:i' ) ) ?>"></p>
            <p><label for="<?= esc_attr( $id ) ?>-type">Type</label>
               <select id="<?= esc_attr( $id ) ?>-type" name="type">
                   <?php foreach ( [ 'form' => 'Form', 'landing' => 'Landing page', 'website' => 'Website' ] as $k => $l ): ?>
                       <option value="<?= esc_attr( $k ) ?>" <?= selected( $c['type'] ?? 'form', $k, false ) ?>><?= esc_html( $l ) ?></option>
                   <?php endforeach; ?>
               </select></p>
            <p><label for="<?= esc_attr( $id ) ?>-form">Which form</label>
               <select id="<?= esc_attr( $id ) ?>-form" name="form">
                   <?php foreach ( $forms as $k => $l ): ?>
                       <option value="<?= esc_attr( $k ) ?>" <?= selected( $is_edit ? ( $c['form'] ?? '' ) : $form, $k, false ) ?>><?= esc_html( $l ) ?></option>
                   <?php endforeach; ?>
               </select></p>
        </div>
        <p><label for="<?= esc_attr( $id ) ?>-title">Title</label>
           <input type="text" id="<?= esc_attr( $id ) ?>-title" name="title" required maxlength="200"
                  placeholder="Shortened the implant estimator to 4 questions" value="<?= esc_attr( $c['title'] ?? '' ) ?>"></p>
        <div class="grid two">
            <p><label for="<?= esc_attr( $id ) ?>-before">Before</label>
               <textarea id="<?= esc_attr( $id ) ?>-before" name="before" rows="2" placeholder="What it was"><?= esc_textarea( $c['before'] ?? '' ) ?></textarea></p>
            <p><label for="<?= esc_attr( $id ) ?>-after">After</label>
               <textarea id="<?= esc_attr( $id ) ?>-after" name="after" rows="2" placeholder="What it is now"><?= esc_textarea( $c['after'] ?? '' ) ?></textarea></p>
        </div>
        <p><label for="<?= esc_attr( $id ) ?>-details">Details</label>
           <textarea id="<?= esc_attr( $id ) ?>-details" name="details" rows="2" placeholder="Why, and anything else worth knowing"><?= esc_textarea( $c['details'] ?? '' ) ?></textarea></p>
        <p><label for="<?= esc_attr( $id ) ?>-pages">Pages <span class="hint">one path per line, e.g. /invisalign/</span></label>
           <textarea id="<?= esc_attr( $id ) ?>-pages" name="pages" rows="2"><?= esc_textarea( implode( "\n", (array) ( $c['pages'] ?? [] ) ) ) ?></textarea></p>
        <p class="submit">
            <button class="button button-primary"><?= $is_edit ? 'Save change' : 'Add change' ?></button>
            <button type="button" class="button cfg-ch-cancel">Cancel</button>
        </p>
    </form>
    <?php
}

/* ═══════════════════════════════════════════════════════════════
   Settings changes log themselves.
   Hooked to the plugin's own options, and only when they are saved from
   this plugin's settings screen in wp-admin (not by a migration or a
   background task). Silent when the bridge is missing, and never allowed
   to break a save. Secrets are recorded as changed, never with values.
   ═══════════════════════════════════════════════════════════════ */
add_action( 'update_option_' . CFG_OPTION, 'cfg_ch_on_settings_saved', 10, 2 );
add_action( 'update_option_' . CFG_ALG_OPTION, 'cfg_ch_on_aligner_saved', 10, 2 );

function cfg_ch_is_admin_save(): bool {
    return is_admin()
        && isset( $_POST['option_page'] ) && $_POST['option_page'] === CFG_SLUG
        && current_user_can( 'manage_options' );
}

/** Which form a settings key belongs to, and how a visitor would feel it. */
function cfg_ch_key_meta( string $key ): ?array {
    /* Admin-only: analytics labels and the landing-page tracking lists. */
    if ( preg_match( '/^(imp|alg)_an_lbl_/', $key ) ) return null;
    if ( in_array( $key, [ 'imp_landing_pages', 'alg_landing_pages', 'contact_landing_pages' ], true ) ) return null;

    $secret = in_array( $key, [ 'ghl_api_key', 'ghl_location_id', 'spam_recaptcha_secret', 'spam_recaptcha_site' ], true );
    if ( strpos( $key, 'imp_' ) === 0 ) return [ 'form' => 'implant', 'type' => 'form', 'area' => 'Implant estimator', 'secret' => false, 'short' => substr( $key, 4 ) ];
    if ( strpos( $key, 'alg_' ) === 0 ) return [ 'form' => 'aligner', 'type' => 'form', 'area' => 'Aligner quiz',      'secret' => false, 'short' => substr( $key, 4 ) ];
    if ( strpos( $key, 'bm_' )  === 0 ) return [ 'form' => '',        'type' => 'landing', 'area' => 'Booking method page', 'secret' => false, 'short' => substr( $key, 3 ) ];
    if ( strpos( $key, 'ty_' )  === 0 ) return [ 'form' => '',        'type' => 'form', 'area' => 'Thank-you page',    'secret' => false, 'short' => substr( $key, 3 ) ];
    if ( strpos( $key, 'ghl_' ) === 0 || strpos( $key, 'spam_' ) === 0 ) return [ 'form' => '', 'type' => 'form', 'area' => 'All forms', 'secret' => $secret, 'short' => $key ];
    return [ 'form' => 'contact', 'type' => 'form', 'area' => 'Contact form', 'secret' => false, 'short' => $key ];
}

/** "imp_intro_heading" → "intro heading" (with a few friendlier names). */
function cfg_ch_key_label( string $key, string $short ): string {
    $named = [
        'ghl_api_key' => 'GoHighLevel API key', 'ghl_location_id' => 'GoHighLevel location ID',
        'spam_honeypot' => 'Spam honeypot', 'spam_recaptcha_site' => 'reCAPTCHA site key', 'spam_recaptcha_secret' => 'reCAPTCHA secret key',
        'imp_single_qs' => 'single-tooth questions', 'imp_multi_qs' => 'multiple-teeth questions', 'imp_arch_qs' => 'full-arch questions',
        'imp_ins_q' => 'insurance question', 'imp_router_opts' => 'path options (what to replace)',
        'treatment_options' => 'treatment options', 'btn_text' => 'submit button text', 'success_redirect_url' => 'redirect after submit',
    ];
    if ( isset( $named[ $key ] ) ) return $named[ $key ];
    $l = str_replace( '_', ' ', $short );
    $l = preg_replace( [ '/\bqs\b/', '/\burl\b/', '/\bbtn\b/', '/\bcta\b/', '/\breq\b/', '/\bmsg\b/' ], [ 'questions', 'URL', 'button', 'CTA', 'required', 'message' ], $l );
    return trim( $l );
}

/** A value worth showing in the history: JSON becomes readable lines, long text is cut. */
function cfg_ch_show_value( $v ): string {
    if ( is_array( $v ) ) {
        $v = wp_json_encode( $v );
    }
    $v = trim( (string) $v );
    if ( $v === '' ) return 'not set';
    if ( $v === '1' || $v === '0' ) return $v === '1' ? 'on' : 'off';
    if ( ( $v[0] === '[' || $v[0] === '{' ) && is_array( $j = json_decode( $v, true ) ) ) {
        $v = cfg_ch_flatten( $j );
    }
    return mb_strimwidth( $v, 0, 1500, '…' );
}

/** Questions / option lists as one line each: "Title: option / option". */
function cfg_ch_flatten( array $j, int $depth = 0 ): string {
    $lines = [];
    foreach ( $j as $k => $item ) {
        if ( is_array( $item ) ) {
            $title = $item['title'] ?? $item['question'] ?? $item['label'] ?? ( is_string( $k ) ? $k : '' );
            $opts  = [];
            foreach ( [ 'opts', 'options', 'choices', 'items' ] as $ok ) {
                if ( ! empty( $item[ $ok ] ) && is_array( $item[ $ok ] ) ) {
                    foreach ( $item[ $ok ] as $o ) {
                        $opts[] = is_array( $o ) ? (string) ( $o['label'] ?? $o['value'] ?? '' ) : (string) $o;
                    }
                }
            }
            $line = trim( (string) ( is_scalar( $title ) ? $title : '' ) );
            if ( isset( $item['enabled'] ) && ! $item['enabled'] ) $line .= ' (off)';
            if ( $opts ) $line .= ': ' . implode( ' / ', array_filter( $opts, 'strlen' ) );
            if ( $line === '' && $depth < 2 ) $line = cfg_ch_flatten( $item, $depth + 1 );
            if ( $line !== '' ) $lines[] = $line;
        } elseif ( is_scalar( $item ) && (string) $item !== '' ) {
            $lines[] = ( is_string( $k ) ? $k . ': ' : '' ) . $item;
        }
    }
    return implode( "\n", $lines );
}

function cfg_ch_on_settings_saved( $old, $new ): void {
    if ( ! function_exists( 'cb_log_change' ) || ! cfg_ch_is_admin_save() ) return;
    try {
        $old = is_array( $old ) ? $old : [];
        $new = is_array( $new ) ? $new : [];
        $groups = [];
        foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $key ) {
            $key  = (string) $key;
            $meta = cfg_ch_key_meta( $key );
            if ( ! $meta ) continue;
            $was = $old[ $key ] ?? ''; $now = $new[ $key ] ?? '';
            if ( is_array( $was ) || is_array( $now ) ) {
                if ( wp_json_encode( $was ) === wp_json_encode( $now ) ) continue;
            } elseif ( trim( (string) $was ) === trim( (string) $now ) ) {
                continue;
            }
            /* A JSON field re-encoded without a real change is not a change. */
            if ( is_string( $was ) && is_string( $now ) && ( $jw = json_decode( $was, true ) ) !== null && $jw === json_decode( $now, true ) ) continue;
            $g = $meta['form'] . '|' . $meta['type'] . '|' . $meta['area'];
            $groups[ $g ]['meta']    = $meta;
            $groups[ $g ]['items'][] = [ 'key' => $key, 'label' => cfg_ch_key_label( $key, $meta['short'] ), 'was' => $was, 'now' => $now, 'secret' => $meta['secret'] ];
        }
        foreach ( $groups as $g ) cfg_ch_log_group( $g['meta'], $g['items'] );
    } catch ( \Throwable $e ) { /* analytics must never break a save */ }
}

function cfg_ch_log_group( array $meta, array $items ): void {
    $base = [
        'date'   => current_time( 'Y-m-d H:i' ),
        'form'   => $meta['form'],
        'type'   => $meta['type'],
        'source' => 'auto',
    ];
    $details = 'Saved in WordPress admin (Contact Form + GoHighLevel settings, ' . $meta['area'] . ').';
    $show = fn( $c, $which ) => $c['secret'] ? ( trim( (string) $c[ $which ] ) === '' ? 'not set' : 'set (value not stored here)' ) : cfg_ch_show_value( $c[ $which ] );

    /* Several fields at once would bury the history under near-identical
       rows, so that becomes one entry naming them. */
    if ( count( $items ) > 3 ) {
        cb_log_change( $base + [
            'title'   => sprintf( 'Form settings: %d fields changed (%s)', count( $items ), $meta['area'] ),
            'before'  => '',
            'after'   => implode( ', ', wp_list_pluck( $items, 'label' ) ),
            'details' => $details . ' Values are not listed for a bulk edit.',
        ] );
        return;
    }
    foreach ( $items as $c ) {
        cb_log_change( $base + [
            'title'   => 'Form settings: ' . ( $meta['area'] !== 'Contact form' && $meta['area'] !== 'All forms' ? $meta['area'] . ' ' : '' ) . $c['label'] . ' changed',
            'before'  => $show( $c, 'was' ),
            'after'   => $show( $c, 'now' ),
            'details' => $details,
        ] );
    }
}

/** The aligner quiz's steps: one entry per step that changed. */
function cfg_ch_on_aligner_saved( $old, $new ): void {
    if ( ! function_exists( 'cb_log_change' ) || ! cfg_ch_is_admin_save() ) return;
    try {
        $old = is_array( $old ) ? array_values( $old ) : [];
        $new = is_array( $new ) ? array_values( $new ) : [];
        $sum = function ( $st ): string {
            if ( ! is_array( $st ) ) return '';
            $out = [];
            foreach ( [ 'type', 'question', 'title', 'subtitle', 'hint', 'bullets', 'btn_text', 'field_key' ] as $k ) {
                if ( isset( $st[ $k ] ) && is_scalar( $st[ $k ] ) && (string) $st[ $k ] !== '' ) $out[] = $k . ': ' . $st[ $k ];
            }
            if ( ! empty( $st['choices'] ) && is_array( $st['choices'] ) ) {
                $out[] = 'choices: ' . implode( ' / ', array_map( fn( $c ) => is_array( $c ) ? (string) ( $c['label'] ?? '' ) : (string) $c, $st['choices'] ) );
            }
            return implode( "\n", $out );
        };
        $name = fn( $st, $i ) => is_array( $st ) ? mb_strimwidth( (string) ( $st['question'] ?? $st['title'] ?? ( 'step ' . ( $i + 1 ) ) ), 0, 60, '…' ) : 'step ' . ( $i + 1 );

        $changed = [];
        $n = max( count( $old ), count( $new ) );
        for ( $i = 0; $i < $n; $i++ ) {
            $a = $sum( $old[ $i ] ?? null ); $b = $sum( $new[ $i ] ?? null );
            if ( $a === $b ) {
                /* images and other details */
                if ( wp_json_encode( $old[ $i ] ?? null ) === wp_json_encode( $new[ $i ] ?? null ) ) continue;
            }
            $changed[] = [ 'i' => $i, 'was' => $a, 'now' => $b, 'label' => $name( $new[ $i ] ?? $old[ $i ] ?? null, $i ) ];
        }
        if ( ! $changed ) return;
        $base = [ 'date' => current_time( 'Y-m-d H:i' ), 'form' => 'aligner', 'type' => 'form', 'source' => 'auto',
                  'details' => 'Saved in WordPress admin (Contact Form + GoHighLevel settings, Aligner quiz questions).' ];
        if ( count( $changed ) > 3 || count( $old ) !== count( $new ) ) {
            cb_log_change( $base + [
                'title'  => sprintf( 'Form settings: Aligner quiz steps changed (%d of %d)', count( $changed ), count( $new ) ),
                'before' => mb_strimwidth( implode( "\n", array_map( fn( $st, $i ) => ( $i + 1 ) . '. ' . $name( $st, $i ), $old, array_keys( $old ) ) ), 0, 1500, '…' ),
                'after'  => mb_strimwidth( implode( "\n", array_map( fn( $st, $i ) => ( $i + 1 ) . '. ' . $name( $st, $i ), $new, array_keys( $new ) ) ), 0, 1500, '…' ),
            ] );
            return;
        }
        foreach ( $changed as $c ) {
            cb_log_change( $base + [
                'title'  => 'Form settings: Aligner quiz step ' . ( $c['i'] + 1 ) . ' (' . $c['label'] . ') changed',
                'before' => mb_strimwidth( $c['was'] !== '' ? $c['was'] : 'not set', 0, 1500, '…' ),
                'after'  => mb_strimwidth( $c['now'] !== '' ? $c['now'] : 'removed', 0, 1500, '…' ),
            ] );
        }
    } catch ( \Throwable $e ) { /* analytics must never break a save */ }
}
