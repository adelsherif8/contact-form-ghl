<?php
/**
 * Analytics screen (Settings → Analytics): every chart for all forms or for
 * one form, the change history under the Daily Submissions chart, and the
 * before/after compare mode that switches every chart to two windows.
 *
 * Rendered server-side, both on page load (state from the URL) and through
 * the cfg_analytics_refresh AJAX call. Each section renders inside its own
 * try/catch so one broken chart can never take wp-admin down with it.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Run one section; on any error drop its half-written HTML and say so. */
function cfg_an_section( string $name, callable $fn ): void {
    $level = ob_get_level();
    ob_start();
    try {
        $fn();
        echo ob_get_clean();
    } catch ( \Throwable $e ) {
        while ( ob_get_level() > $level ) ob_end_clean();
        echo '<div class="cfg-an-card cfg-an-full cfg-an-failed">This section could not load (' . esc_html( $name ) . ').</div>';
    }
}

/** Read the screen's state from a request array ($_GET on load, $_POST over AJAX). */
function cfg_an_state_from( array $src ): array {
    $range = cfg_analytics_resolve_range(
        sanitize_key( $src['cfg_an_range'] ?? ( $src['preset'] ?? '1m' ) ),
        sanitize_text_field( wp_unslash( $src['cfg_an_from'] ?? ( $src['from'] ?? '' ) ) ),
        sanitize_text_field( wp_unslash( $src['cfg_an_to'] ?? ( $src['to'] ?? '' ) ) )
    );
    $win = (int) ( $src['cfg_an_win'] ?? ( $src['win'] ?? 0 ) );
    return [
        'range' => $range,
        'form'  => cfg_an_clean_form( $src['cfg_an_form'] ?? ( $src['form'] ?? '' ) ),
        'cmp'   => preg_replace( '/[^a-z0-9]/i', '', (string) ( $src['cfg_an_cmp'] ?? ( $src['cmp'] ?? '' ) ) ),
        'win'   => in_array( $win, CFG_CH_WINDOWS, true ) ? $win : CFG_CH_DEFAULT_WIN,
    ];
}

/* ── Step labels for the per-form funnels ── */
function cfg_an_imp_labels(): array {
    $s = get_option( CFG_OPTION, [] ) + cfg_defaults();
    return [
        '_landing' => $s['imp_an_lbl_landing']  ?? 'Marketing page visit (came from landing page)',
        '_view'    => $s['imp_an_lbl_view']     ?? 'Visitor reached the implant estimator page',
        '_complete'=> $s['imp_an_lbl_complete'] ?? 'Submitted form (became a lead)',
        'intro'  =>'Intro screen','router'=>'Clicked "Get My Estimate" → path selection','summary'=>'Summary (reached estimate)',
        'a1'=>'[Single] Where is the tooth located?','a2'=>'[Single] How long has the tooth been missing?',
        'a3'=>'[Single] Bone graft needed?','a4'=>'[Single] Describe your situation',
        'm1'=>'[Multi] How many teeth to replace?','m2'=>'[Multi] Where are the teeth located?',
        'm3'=>'[Multi] How long have teeth been missing?','m4'=>'[Multi] Bone graft needed?','m5'=>'[Multi] Describe your situation',
        'b1'=>'[Full Arch] Which arch to replace?','b2'=>'[Full Arch] Describe your situation','b3'=>'[Full Arch] How long have teeth been missing?',
        'ins'=>'Do you have dental insurance?','offer'=>'Special offer screen','lead'=>'Contact / lead form',
        'result-single'=>'Result page (single tooth)','result-multiple'=>'Result page (multiple teeth)','result-fullarch'=>'Result page (full arch)',
    ];
}

function cfg_an_alg_labels(): array {
    $s = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $out = [
        '_landing' => $s['alg_an_lbl_landing']  ?? 'Marketing page visit (came from landing page)',
        '_view'    => $s['alg_an_lbl_view']     ?? 'Visitor reached the aligner quiz page',
        '_complete'=> $s['alg_an_lbl_complete'] ?? 'Submitted form (became a lead)',
    ];
    foreach ( cfg_aligner_get() as $i => $step ) {
        $key = ( $step['field_key'] ?? '' ) ?: ( 'step_' . $i );
        $out[ $key ] = $key === 'step_0' ? 'Intro screen (clicked "Start Questions")'
            : mb_strimwidth( (string) ( $step['question'] ?? $step['title'] ?? ( 'Step ' . ( $i + 1 ) ) ), 0, 50, '…' );
    }
    return $out;
}

/* ═══════════════════════════════════════════════════════════════
   The screen
   ═══════════════════════════════════════════════════════════════ */
function cfg_an_render( array $range, array $opts = [] ): string {
    $form   = cfg_an_clean_form( $opts['form'] ?? '' );
    $cmp_id = (string) ( $opts['cmp'] ?? '' );
    $win    = (int) ( $opts['win'] ?? CFG_CH_DEFAULT_WIN );
    if ( ! in_array( $win, CFG_CH_WINDOWS, true ) ) $win = CFG_CH_DEFAULT_WIN;
    $base_url = cfg_an_base_url( $range, $form );

    $cmp = null;
    if ( $cmp_id !== '' && cfg_ch_available() ) {
        try {
            $change = cfg_ch_get( $cmp_id );
            /* A change made to one form is judged on that form, even when opened from "All Forms". */
            if ( $change && $form === '' && in_array( (string) ( $change['form'] ?? '' ), cfg_an_forms(), true ) ) {
                $form     = (string) $change['form'];
                $base_url = cfg_an_base_url( $range, $form );
            }
            if ( $change ) $cmp = cfg_ch_compare( $change, $win, $form );
        } catch ( \Throwable $e ) { $cmp = null; }
    }
    if ( ! $cmp ) $cmp_id = '';
    /* A change with no full day after it yet: show the explanation panel, keep every chart on the normal range. */
    $cmp_panel = $cmp;
    if ( $cmp && (int) $cmp['windows']['actual'] === 0 ) $cmp = null;

    $ctx = [
        'range' => $range, 'form' => $form, 'cmp' => $cmp, 'cmp_id' => $cmp_id, 'base_url' => $base_url,
        'label' => $range['label'],
    ];
    /* One window normally; before + after in compare mode. */
    if ( $cmp ) {
        $w = $cmp['windows'];
        $ctx['B'] = cfg_an_collect( $w['before'][0], $w['before'][1], $form );
        $ctx['A'] = cfg_an_collect( $w['after'][0],  $w['after'][1],  $form );
        $ctx['blabel'] = 'Before (' . date( 'M j', strtotime( $w['before'][0] ) ) . ' – ' . date( 'M j', strtotime( $w['before'][1] ) ) . ')';
        $ctx['alabel'] = 'After (' . date( 'M j', strtotime( $w['after'][0] ) ) . ' – ' . date( 'M j', strtotime( $w['after'][1] ) ) . ')';
        $ctx['chart_from'] = $w['before'][0];
        $ctx['chart_to']   = $w['after'][1];
    } else {
        $ctx['D'] = cfg_an_collect( $range['from'], $range['to'], $form );
        $ctx['chart_from'] = $range['from'];
        $ctx['chart_to']   = $range['to'];
    }
    $has_ev = cfg_an_has_events();

    ob_start();
    cfg_an_styles();
    cfg_an_section( 'form tabs', fn() => cfg_an_tabs( $range, $form ) );

    if ( $cmp_panel ) cfg_an_section( 'before / after', fn() => cfg_ch_render_compare( $cmp_panel, $base_url, $range ) );

    echo '<div class="cfg-an-grid">';
    cfg_an_section( 'Daily Submissions', fn() => cfg_an_daily_card( $ctx ) );
    cfg_an_section( 'Change History', fn() => cfg_ch_render_section( $range, $form, $base_url, $cmp_id ) );
    cfg_an_section( 'Traffic Source', fn() => cfg_an_source_card( $ctx ) );
    cfg_an_section( 'Form Leads & Conversions', fn() => cfg_an_leads_card( $ctx ) );
    cfg_an_section( 'GHL Send Rate', fn() => cfg_an_ghl_card( $ctx ) );
    cfg_an_section( 'Quick Stats', fn() => cfg_an_quick_card( $ctx ) );
    echo '</div>';

    if ( ! $has_ev ) {
        echo '<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:14px 18px;font-size:13px;color:#92400e;margin-bottom:20px;">⏳ Conversion tracking activates after your next site visit. Data will appear here once the first form view is recorded.</div>';
    } else {
        cfg_an_section( 'Conversion Rate', fn() => cfg_an_cr_table( $ctx ) );
        cfg_an_section( 'Conversion Rate chart', fn() => cfg_an_cr_chart( $ctx ) );
        if ( $form === 'implant' || $form === 'aligner' ) {
            cfg_an_section( 'Funnels', fn() => cfg_an_step_cards( $ctx ) );
        } elseif ( $form === 'contact' ) {
            cfg_an_section( 'Contact Form Conversion', fn() => cfg_an_contact_card( $ctx ) );
        }
    }
    return ob_get_clean();
}

/* ── Tabs: All Forms / Implant / Aligner / Contact (links, so the URL keeps them) ── */
function cfg_an_tabs( array $range, string $form ): void {
    global $wpdb;
    $dots = [];
    if ( cfg_an_has_events() ) {
        $evt = $wpdb->prefix . 'cfg_events';
        foreach ( (array) $wpdb->get_col( "SELECT DISTINCT form_type FROM {$evt} WHERE event_type='landing' AND " . cfg_an_where( $range['from'], $range['to'] ) ) as $ft ) $dots[ $ft ] = true;
    }
    $tabs = [ '' => 'All Forms', 'implant' => 'Implant Estimator', 'aligner' => 'Aligner Quiz', 'contact' => 'Contact Form' ];
    echo '<nav class="cfg-an-tabnav" aria-label="Which form">';
    foreach ( $tabs as $k => $l ) {
        $url = cfg_an_base_url( $range, $k );
        printf( '<a href="%s" data-cfg-an data-an-tab="%s" class="%s"%s>%s%s</a>',
            esc_url( $url ), esc_attr( $k === '' ? 'all' : $k ), $form === $k ? 'active' : '',
            $form === $k ? ' aria-current="page"' : '', esc_html( $l ),
            ! empty( $dots[ $k ] ) ? ' <span style="font-size:10px;color:#6366f1;" title="Has landing-page visits in this range">●</span>' : '' );
    }
    echo '</nav>';
}

/* ── Daily Submissions (+ change markers, + both compare windows) ── */
function cfg_an_daily_card( array $ctx ): void {
    $form  = $ctx['form']; $cmp = $ctx['cmp'];
    $daily = cfg_an_daily( $ctx['chart_from'], $ctx['chart_to'], $form );
    $max   = max( 1, max( array_column( $daily, 'cnt' ) ) );
    $total = array_sum( array_column( $daily, 'cnt' ) );
    $colors = cfg_an_form_colors(); $names = cfg_an_form_labels();
    $stack_forms = $form === '' ? cfg_an_forms() : [ $form ];

    $marks = [];
    foreach ( cfg_ch_list( array_filter( [ 'from' => $ctx['chart_from'], 'to' => $ctx['chart_to'], 'form' => $form ] ) ) as $c ) {
        $marks[ substr( $c['date'], 0, 10 ) ][] = $c['title'];
    }
    $sub = $cmp
        ? $ctx['chart_from'] . ' → ' . $ctx['chart_to'] . ', both comparison windows'
        : $ctx['label'];
    ?>
    <div class="cfg-an-card cfg-an-full">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:18px;gap:20px;">
            <div>
                <div style="font-size:15px;font-weight:700;color:#1d2327;margin-bottom:3px;line-height:1.2;">Daily Submissions<?= $form !== '' ? ' — ' . esc_html( $names[ $form ] ) : '' ?></div>
                <div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">Form submissions per day · <?= esc_html( $sub ) ?></div>
            </div>
            <div style="display:flex;gap:18px;align-items:flex-start;flex-shrink:0;">
                <?php if ( $cmp ): ?>
                <div style="text-align:right;">
                    <div style="font-size:24px;font-weight:700;color:#64748b;line-height:1;"><?= (int) $ctx['B']['total'] ?></div>
                    <div style="font-size:10px;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-top:5px;font-weight:600;">Before</div>
                </div>
                <div style="text-align:right;">
                    <div style="font-size:24px;font-weight:700;color:#2271b1;line-height:1;"><?= (int) $ctx['A']['total'] ?></div>
                    <div style="font-size:10px;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-top:5px;font-weight:600;">After</div>
                </div>
                <?php else: ?>
                <div style="text-align:right;">
                    <div style="font-size:24px;font-weight:700;color:#2271b1;line-height:1;"><?= (int) $total ?></div>
                    <div style="font-size:10px;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-top:5px;font-weight:600;">Total</div>
                </div>
                <?php endif; ?>
                <div style="text-align:right;">
                    <div style="font-size:24px;font-weight:700;color:#1d2327;line-height:1;"><?= (int) ( $total > 0 ? $max : 0 ) ?></div>
                    <div style="font-size:10px;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-top:5px;font-weight:600;">Peak day</div>
                </div>
            </div>
        </div>
        <div class="cfg-bar-chart">
        <?php foreach ( $daily as $d ):
            $bar_pct = $d['cnt'] > 0 ? round( $d['cnt'] / $max * 100 ) : 0;
            $side = '';
            if ( $cmp ) {
                $w = $cmp['windows'];
                if ( $d['date'] >= $w['before'][0] && $d['date'] <= $w['before'][1] ) $side = 'win-before';
                elseif ( $d['date'] >= $w['after'][0] && $d['date'] <= $w['after'][1] ) $side = 'win-after';
                elseif ( $d['date'] === $w['change_day'] ) $side = 'win-day';
            }
            $mark = $marks[ $d['date'] ] ?? [];
        ?>
            <div class="cfg-bar-col <?= esc_attr( $side ) ?>">
                <div class="cfg-bar-tip">
                    <div style="font-weight:700;margin-bottom:4px;"><?= esc_html( $d['day_full'] ) ?></div>
                    <div style="color:#9ca3af;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Total: <strong style="color:#fff;font-size:13px;letter-spacing:0;text-transform:none;"><?= (int) $d['cnt'] ?></strong></div>
                    <?php foreach ( $stack_forms as $ft ): $c = $d['forms'][ $ft ] ?? 0; ?>
                    <div class="cfg-bar-tip-row" style="color:<?= $c > 0 ? '#fff' : '#6b7280' ?>;">
                        <span><span class="cfg-bar-tip-dot" style="background:<?= esc_attr( $colors[ $ft ] ) ?>;<?= $c === 0 ? 'opacity:.4;' : '' ?>"></span><?= esc_html( $names[ $ft ] ) ?></span>
                        <strong><?= (int) $c ?></strong>
                    </div>
                    <?php endforeach; ?>
                    <?php if ( $side ): ?>
                    <div style="margin-top:5px;color:#c7d2fe;font-size:10.5px;"><?= esc_html( [ 'win-before' => 'Before window', 'win-after' => 'After window', 'win-day' => 'Change day — not counted' ][ $side ] ) ?></div>
                    <?php endif; ?>
                    <?php foreach ( $mark as $t ): ?>
                    <div style="margin-top:5px;color:#c7d2fe;white-space:normal;max-width:240px;">◆ <?= esc_html( $t ) ?></div>
                    <?php endforeach; ?>
                </div>
                <?php if ( $mark ): ?><span class="cfg-an-mark" title="<?= esc_attr( $d['day'] . ' — ' . implode( '; ', $mark ) ) ?>"></span><?php endif; ?>
                <?php if ( $d['cnt'] === 0 ): ?>
                    <div class="cfg-bar" style="height:4px;background:#e5e7eb;"></div>
                <?php else: ?>
                    <div class="cfg-bar-stack" style="height:<?= (int) $bar_pct ?>%;">
                        <?php
                        $shown = 0;
                        foreach ( $stack_forms as $ft ):
                            $c = $d['forms'][ $ft ] ?? 0;
                            if ( $c <= 0 ) continue;
                            $shown += $c; ?>
                        <div style="flex:<?= (int) $c ?>;background:<?= esc_attr( $colors[ $ft ] ) ?>;"></div>
                        <?php endforeach;
                        /* review-form entries are counted in the All view's total */
                        if ( $d['cnt'] > $shown ): ?>
                        <div style="flex:<?= (int) ( $d['cnt'] - $shown ) ?>;background:#cbd5e1;"></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
        <div style="display:flex;gap:14px;margin-top:10px;font-size:11px;color:#6b7280;align-items:center;flex-wrap:wrap;">
            <?php foreach ( $stack_forms as $ft ): ?>
            <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:8px;height:8px;border-radius:50%;background:<?= esc_attr( $colors[ $ft ] ) ?>;"></span><?= esc_html( $names[ $ft ] ) ?></span>
            <?php endforeach; ?>
            <?php if ( $cmp ): ?>
                <span class="cfg-an-legend"><span class="sw before"></span> before <span class="sw day"></span> change day, not counted <span class="sw after"></span> after</span>
            <?php elseif ( $marks ): ?>
                <span class="cfg-an-legend"><span class="sw mark"></span> a logged change — hover for its title</span>
            <?php endif; ?>
            <span style="color:#9ca3af;margin-left:auto;">Hover any day for breakdown</span>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:10px;color:#9ca3af;margin-top:4px;">
            <?php $mid = (int) floor( ( count( $daily ) - 1 ) / 2 ); ?>
            <span><?= esc_html( $daily[0]['day'] ) ?></span>
            <?php if ( count( $daily ) > 2 ): ?><span><?= esc_html( $daily[ $mid ]['day'] ) ?></span><?php endif; ?>
            <span><?= esc_html( $daily[ count( $daily ) - 1 ]['day'] ) ?></span>
        </div>
    </div>
    <?php
}

/* Small helpers for the before → after cells */
function cfg_an_delta_txt( $b, $a, bool $pts = false ): string {
    if ( $pts ) {
        $d = round( (float) $a - (float) $b, 1 );
        $tone = abs( $d ) < 0.05 ? 'flat' : ( $d > 0 ? 'good' : 'bad' );
        return '<span class="cfg-an-d tone-' . $tone . '">' . esc_html( sprintf( '%+.1f points', $d ) ) . '</span>';
    }
    $d = cfg_ch_delta( (float) $b, (float) $a );
    if ( $d === null ) return '<span class="cfg-an-d tone-flat">no baseline</span>';
    $tone = $d == 0.0 ? 'flat' : ( $d > 0 ? 'good' : 'bad' );
    return '<span class="cfg-an-d tone-' . $tone . '">' . esc_html( sprintf( '%+.1f%%', $d ) ) . '</span>';
}

/* ── Traffic Source ── */
function cfg_an_source_card( array $ctx ): void {
    $colors = [ 'Google Ads' => '#4285f4', 'UTM Campaign' => '#f59e0b', 'Other / not tagged' => '#10b981' ];
    echo '<div class="cfg-an-card"><h3>Traffic Source</h3>';
    if ( $ctx['cmp'] ) {
        $B = $ctx['B']['src']; $A = $ctx['A']['src'];
        $bt = max( 1, array_sum( $B ) ); $at = max( 1, array_sum( $A ) );
        echo '<table class="cfg-an-ba"><thead><tr><th></th><th>Before</th><th>After</th><th>Change</th></tr></thead><tbody>';
        foreach ( $colors as $label => $col ) {
            printf( '<tr><th scope="row"><span class="dot" style="background:%s"></span>%s</th><td><b>%d</b> <span>%d%%</span></td><td><b>%d</b> <span>%d%%</span></td><td>%s</td></tr>',
                esc_attr( $col ), esc_html( $label ), (int) $B[ $label ], round( $B[ $label ] / $bt * 100 ), (int) $A[ $label ], round( $A[ $label ] / $at * 100 ), cfg_an_delta_txt( $B[ $label ], $A[ $label ] ) );
        }
        echo '</tbody></table></div>';
        return;
    }
    $src = $ctx['D']['src']; $tot = max( 1, array_sum( $src ) );
    if ( ! array_sum( $src ) ) { echo '<p style="font-size:13px;color:#9ca3af;margin:0;">No leads in this range.</p></div>'; return; }
    foreach ( $src as $label => $count ):
        $pct = round( $count / $tot * 100 ); ?>
        <div class="cfg-src-row">
            <span style="width:8px;height:8px;border-radius:50%;background:<?= esc_attr( $colors[ $label ] ) ?>;flex-shrink:0;display:inline-block;"></span>
            <span class="cfg-src-label"><?= esc_html( $label ) ?></span>
            <div class="cfg-src-bar-bg"><div class="cfg-src-bar-fill" style="width:<?= (int) $pct ?>%;background:<?= esc_attr( $colors[ $label ] ) ?>;"></div></div>
            <span style="font-size:12px;color:#374151;width:60px;text-align:right;flex-shrink:0;white-space:nowrap;"><strong><?= (int) $count ?></strong> <span style="color:#9ca3af;font-weight:400;"><?= (int) $pct ?>%</span></span>
        </div>
    <?php endforeach;
    echo '</div>';
}

/* ── Form Leads & Conversions ── */
function cfg_an_leads_card( array $ctx ): void {
    $fc = cfg_an_form_colors(); $fl = cfg_an_form_labels();
    $forms = $ctx['form'] === '' ? cfg_an_forms() : [ $ctx['form'] ];
    $rate = fn( $f, $e ) => $e > 0 ? (int) min( 100, round( $f / $e * 100 ) ) : null;
    $rcol = fn( $r ) => $r !== null ? ( $r >= 50 ? '#16a34a' : ( $r >= 25 ? '#f59e0b' : '#dc2626' ) ) : '#9ca3af';
    ?>
    <div class="cfg-an-card">
        <h3>Form Leads &amp; Conversions <span style="font-size:11px;font-weight:400;color:#9ca3af;text-transform:none;letter-spacing:0;"><?= esc_html( $ctx['cmp'] ? 'before vs after' : $ctx['label'] ) ?></span></h3>
    <?php if ( $ctx['cmp'] ):
        foreach ( $forms as $fk ):
            $b = $ctx['B']['cr'][ $fk ]; $a = $ctx['A']['cr'][ $fk ];
            $bf = $b['complete'] ?? 0; $be = $b['start'] ?? 0; $af = $a['complete'] ?? 0; $ae = $a['start'] ?? 0;
            $br = $rate( $bf, $be ); $ar = $rate( $af, $ae ); ?>
        <div style="margin-bottom:16px;">
            <div style="font-size:12px;font-weight:600;color:<?= esc_attr( $fc[ $fk ] ) ?>;margin-bottom:6px;"><?= esc_html( $fl[ $fk ] ) ?></div>
            <div class="cfg-an-ba2">
                <div><span class="k">Before</span><b style="color:<?= esc_attr( $rcol( $br ) ) ?>"><?= $br !== null ? (int) $br . '%' : '—' ?></b><small><?= (int) $bf ?> leads / <?= (int) $be ?> started · <?= (int) ( $b['view'] ?? 0 ) ?> visitors</small></div>
                <div><span class="k">After</span><b style="color:<?= esc_attr( $rcol( $ar ) ) ?>"><?= $ar !== null ? (int) $ar . '%' : '—' ?></b><small><?= (int) $af ?> leads / <?= (int) $ae ?> started · <?= (int) ( $a['view'] ?? 0 ) ?> visitors</small></div>
                <div><span class="k">Change</span><?= ( $br !== null && $ar !== null ) ? cfg_an_delta_txt( $br, $ar, true ) : '<span class="cfg-an-d tone-flat">—</span>' ?><small>leads <?= cfg_an_delta_txt( $bf, $af ) ?></small></div>
            </div>
        </div>
        <?php endforeach;
    else:
        $cr = $ctx['D']['cr'];
        $max = max( 1, max( array_map( fn( $fk ) => $cr[ $fk ]['start'] ?? 0, $forms ) ) );
        foreach ( $forms as $fkey ):
            $entered = $cr[ $fkey ]['start'] ?? 0; $filled = $cr[ $fkey ]['complete'] ?? 0; $visited = $cr[ $fkey ]['view'] ?? 0;
            $r = $rate( $filled, $entered );
            $bar_total = round( $entered / $max * 100 ); $fill_pct = $entered > 0 ? min( 100, round( $filled / $entered * 100 ) ) : 0; ?>
        <div style="margin-bottom:16px;">
            <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:5px;">
                <span style="font-size:12px;font-weight:600;color:<?= esc_attr( $fc[ $fkey ] ) ?>;"><?= esc_html( $fl[ $fkey ] ) ?></span>
                <span style="font-size:12px;color:#374151;">
                    <strong style="color:<?= esc_attr( $rcol( $r ) ) ?>;"><?= (int) $filled ?></strong> leads /
                    <strong><?= (int) $entered ?></strong> started
                    <?php if ( $r !== null ): ?>&nbsp;<strong style="font-size:13px;color:<?= esc_attr( $rcol( $r ) ) ?>;"><?= (int) $r ?>%</strong><?php endif; ?>
                </span>
            </div>
            <div style="height:14px;border-radius:7px;background:#f3f4f6;overflow:hidden;">
                <div style="width:<?= (int) $bar_total ?>%;height:100%;border-radius:7px;background:#e2e8f0;position:relative;">
                    <div style="position:absolute;left:0;top:0;height:100%;width:<?= (int) $fill_pct ?>%;background:<?= esc_attr( $fc[ $fkey ] ) ?>;border-radius:7px;"></div>
                </div>
            </div>
            <div style="font-size:10px;color:#9ca3af;margin-top:3px;"><?= (int) $visited ?> unique visitors</div>
        </div>
        <?php endforeach;
    endif; ?>
        <p style="font-size:10px;color:#d1d5db;margin:4px 0 0;">Visitors = people who opened a page with the form (1 per person) · Started = began filling the form · Bar = leads ÷ started</p>
    </div>
    <?php
}

/* ── GHL Send Rate ── */
function cfg_an_ghl_dial( int $pct, int $size = 80 ): string {
    $col = $pct >= 90 ? '#16a34a' : ( $pct >= 70 ? '#f59e0b' : '#dc2626' );
    return '<div style="position:relative;width:' . $size . 'px;height:' . $size . 'px;flex-shrink:0;">'
        . '<svg viewBox="0 0 36 36" style="width:' . $size . 'px;height:' . $size . 'px;transform:rotate(-90deg)" aria-hidden="true">'
        . '<circle cx="18" cy="18" r="15.9" fill="none" stroke="#f3f4f6" stroke-width="3.5"/>'
        . '<circle cx="18" cy="18" r="15.9" fill="none" stroke="' . $col . '" stroke-width="3.5" stroke-dasharray="' . $pct . ' 100" stroke-linecap="round"/>'
        . '</svg><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:' . ( $size > 70 ? 16 : 13 ) . 'px;font-weight:700;color:' . $col . ';">' . $pct . '%</div></div>';
}

function cfg_an_ghl_card( array $ctx ): void {
    $fparam = $ctx['form'] !== '' ? '&filter_type=' . $ctx['form'] : '';
    echo '<div class="cfg-an-card"><h3>GHL Send Rate</h3>';
    if ( $ctx['cmp'] ) {
        echo '<div class="cfg-an-ba2" style="grid-template-columns:1fr 1fr;">';
        foreach ( [ 'B' => 'Before', 'A' => 'After' ] as $k => $lbl ) {
            $d = $ctx[ $k ];
            if ( $d['success_pct'] === null ) { echo '<div><span class="k">' . esc_html( $lbl ) . '</span><small>No leads</small></div>'; continue; }
            echo '<div style="display:flex;align-items:center;gap:14px;"><span>' . cfg_an_ghl_dial( (int) $d['success_pct'], 64 ) . '</span><span><span class="k">' . esc_html( $lbl ) . '</span>'
               . '<small><strong>' . (int) $d['success'] . '</strong> sent · <strong>' . (int) $d['errors'] . '</strong> failed</small></span></div>';
        }
        echo '</div></div>';
        return;
    }
    $D = $ctx['D'];
    if ( $D['success_pct'] === null ) { echo '<p style="font-size:13px;color:#9ca3af;margin:0;">No leads in this range, so nothing was sent to GHL.</p></div>'; return; }
    ?>
    <div style="display:flex;align-items:center;gap:24px;margin-bottom:18px;">
        <?= cfg_an_ghl_dial( (int) $D['success_pct'] ) ?>
        <div style="display:flex;flex-direction:column;gap:8px;">
            <div style="display:flex;align-items:center;gap:8px;">
                <span style="width:20px;height:20px;border-radius:50%;background:#dcfce7;display:flex;align-items:center;justify-content:center;font-size:11px;color:#16a34a;flex-shrink:0;">✓</span>
                <span style="font-size:13px;color:#374151;"><strong><?= (int) $D['success'] ?></strong> sent successfully</span>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                <span style="width:20px;height:20px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;font-size:11px;color:#dc2626;flex-shrink:0;">✗</span>
                <span style="font-size:13px;color:#374151;"><strong><?= (int) $D['errors'] ?></strong> failed</span>
            </div>
        </div>
    </div>
    <?php if ( $D['errors'] > 0 ): ?>
    <a href="<?= esc_url( admin_url( 'admin.php?page=' . CFG_SLUG . '&cfg_tab=entries&filter_status=error' . $fparam ) ) ?>" style="font-size:12px;color:#b91c1c;display:inline-flex;align-items:center;gap:4px;">View all failed leads (any date) →</a>
    <?php else: ?>
    <p style="font-size:12px;color:#16a34a;margin:0;background:#f0fdf4;border-radius:6px;padding:8px 12px;">Every lead in this range reached GHL.</p>
    <?php endif;
    echo '</div>';
}

/* ── Quick Stats ── */
function cfg_an_quick_card( array $ctx ): void {
    $q = cfg_an_quick( $ctx['form'] );
    echo '<div class="cfg-an-card"><h3>Quick Stats</h3><div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">';
    $tile = function ( $num, $lbl, $hi = false ) {
        echo '<div class="cfg-an-stat-tile"' . ( $hi ? ' style="background:#eff6ff;"' : '' ) . '>'
           . '<div class="cfg-an-stat-num"' . ( $hi ? ' style="color:#2271b1;"' : '' ) . '>' . $num . '</div>'
           . '<div class="cfg-an-stat-lbl"' . ( $hi ? ' style="color:#93c5fd;"' : '' ) . '>' . esc_html( $lbl ) . '</div></div>';
    };
    if ( $ctx['cmp'] ) {
        $b = (int) $ctx['B']['total']; $a = (int) $ctx['A']['total'];
        $tile( $b, 'Before window' );
        $tile( $a, 'After window', true );
        $d = cfg_ch_delta( (float) $b, (float) $a );
        $tile( $d === null ? '—' : esc_html( sprintf( '%+.0f%%', $d ) ), 'Change in leads' );
        $tile( (int) $q['all'], 'All-time leads' );
    } else {
        $tile( (int) $q['today'], 'Today' );
        $tile( (int) $q['week'], 'Last 7 days' );
        $tile( (int) $ctx['D']['total'], $ctx['label'], true );
        $tile( (int) $q['all'], 'All-time leads' );
    }
    echo '</div></div>';
}

/* ── Conversion Rate table ── */
function cfg_an_ev_cell( array $map ): string {
    $started = $map['start'] ?? 0; $comp = $map['complete'] ?? 0;
    if ( ! $started && ! $comp ) return '<span style="color:#9ca3af;font-size:12px;">—</span>';
    if ( ! $started ) return '<div style="text-align:right;"><strong style="font-size:14px;color:#9ca3af;">—</strong><div style="font-size:11px;color:#9ca3af;margin-top:1px;">' . (int) $comp . ' leads (starts not recorded)</div></div>';
    $pct = (int) min( 100, round( $comp / $started * 100 ) );
    $col = $pct >= 50 ? '#16a34a' : ( $pct >= 25 ? '#f59e0b' : '#dc2626' );
    return '<div style="text-align:right;"><strong style="font-size:14px;color:' . $col . ';">' . (int) $pct . '%</strong><div style="font-size:11px;color:#9ca3af;margin-top:1px;">' . (int) $comp . ' leads / ' . (int) $started . ' started</div></div>';
}

function cfg_an_call_cell( $range_cnt, $today_cnt, $range_sessions = 0, string $today_word = 'today' ): string {
    if ( ! $range_cnt && ! $today_cnt ) return '<div style="text-align:right;"><span style="color:#9ca3af;font-size:12px;">—</span></div>';
    return '<div style="text-align:right;"><strong style="font-size:14px;color:#1d2327;">' . (int) $range_cnt . '</strong><div style="font-size:11px;color:#9ca3af;margin-top:1px;">' . (int) $range_sessions . ' people · ' . (int) $today_cnt . ' ' . esc_html( $today_word ) . '</div></div>';
}

function cfg_an_cr_table( array $ctx ): void {
    $labels = [ '_all' => 'All Forms', 'contact' => 'Contact Form', 'aligner' => 'Aligner Quiz', 'implant' => 'Implant Estimator' ];
    $colors = [ '_all' => '#374151' ] + cfg_an_form_colors();
    $cmp = $ctx['cmp'];
    $L = $cmp ? $ctx['B'] : $ctx['D'];
    $R = $cmp ? $ctx['A'] : cfg_an_today_cr();
    if ( $ctx['form'] !== '' ) {
        $labels = [ $ctx['form'] => $labels[ $ctx['form'] ] ];
    } elseif ( ! empty( $L['calls']['site'] ) || ! empty( $R['calls']['site'] ) ) {
        /* Calls on pages that aren't a landing page get their own row so the total adds up. */
        $labels['site'] = 'Other Pages (calls only)';
        $colors['site'] = '#6b7280';
    }
    $th = 'text-align:right;padding:0 16px 10px 0;color:#9ca3af;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #f3f4f6;';
    ?>
    <div class="cfg-an-card" style="margin-bottom:20px;">
        <h3>Conversion Rate <span style="font-size:10px;font-weight:500;color:#c4b5fd;text-transform:none;letter-spacing:0;margin-left:4px;">leads ÷ people who started the form</span></h3>
        <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;"><table style="width:100%;min-width:520px;border-collapse:collapse;font-size:13px;">
            <thead>
                <tr>
                    <th style="text-align:left;padding:0 0 10px;color:#9ca3af;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;width:34%;border-bottom:1px solid #f3f4f6;">Form</th>
                    <?php if ( $cmp ): ?>
                    <th style="<?= $th ?>"><?= esc_html( $ctx['blabel'] ) ?></th>
                    <th style="<?= $th ?>"><?= esc_html( $ctx['alabel'] ) ?></th>
                    <th style="<?= $th ?>">Change</th>
                    <?php else: ?>
                    <th style="<?= $th ?>">Today</th>
                    <th style="<?= $th ?>"><?= esc_html( $ctx['label'] ) ?></th>
                    <?php endif; ?>
                    <th style="<?= str_replace( 'padding:0 16px 10px 0', 'padding:0 0 10px', $th ) ?>" title="Every tap on a phone link is counted; unique = distinct sessions">Call taps</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $labels as $key => $label ):
                $is_all = $key === '_all';
                $l = $L['cr'][ $key ] ?? []; $r = $R['cr'][ $key ] ?? [];
            ?>
            <tr style="border-bottom:1px solid #f3f4f6;<?= $is_all ? 'background:#fafafa;' : '' ?>">
                <td style="padding:11px 0 11px 10px;border-left:3px solid <?= esc_attr( $colors[ $key ] ) ?>;<?= $is_all ? 'font-weight:700;' : '' ?>color:<?= esc_attr( $colors[ $key ] ) ?>;"><?= esc_html( $label ) ?></td>
                <?php if ( $cmp ):
                    $lr = ( $l['start'] ?? 0 ) > 0 ? ( $l['complete'] ?? 0 ) / $l['start'] * 100 : null;
                    $rr = ( $r['start'] ?? 0 ) > 0 ? ( $r['complete'] ?? 0 ) / $r['start'] * 100 : null; ?>
                <td style="padding:11px 16px 11px 0;"><?= cfg_an_ev_cell( $l ) ?></td>
                <td style="padding:11px 16px 11px 0;"><?= cfg_an_ev_cell( $r ) ?></td>
                <td style="padding:11px 16px 11px 0;text-align:right;"><?= ( $lr !== null && $rr !== null ) ? cfg_an_delta_txt( round( $lr, 1 ), round( $rr, 1 ), true ) : '<span class="cfg-an-d tone-flat">—</span>' ?></td>
                <td style="padding:11px 0;"><?= cfg_an_call_cell( $R['calls'][ $key ] ?? 0, $L['calls'][ $key ] ?? 0, $R['call_sess'][ $key ] ?? 0, 'before' ) ?></td>
                <?php else: ?>
                <td style="padding:11px 16px 11px 0;"><?= cfg_an_ev_cell( $r ) ?></td>
                <td style="padding:11px 16px 11px 0;"><?= cfg_an_ev_cell( $l ) ?></td>
                <td style="padding:11px 0;"><?= cfg_an_call_cell( $L['calls'][ $key ] ?? 0, $R['calls'][ $key ] ?? 0, $L['call_sess'][ $key ] ?? 0 ) ?></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p style="font-size:10px;color:#d1d5db;margin:12px 0 0;">Started = people who began filling the form · Leads = forms actually sent · Call taps = taps on a phone number link <?= $cmp ? 'in the after window ("people" = different visitors; "before" = taps in the before window)' : 'in the selected range ("people" = different visitors)' ?></p>
    </div>
    <?php
}

/* ── Conversion Rate line chart ── */
function cfg_an_cr_chart( array $ctx ): void {
    $cmp  = $ctx['cmp'];
    $days = cfg_an_daily( $ctx['chart_from'], $ctx['chart_to'], $ctx['form'] );
    $pts  = [];
    foreach ( $days as $d ) {
        $pts[] = [ 'date' => $d['date'], 'day' => $d['day'], 'rate' => $d['start'] > 0 ? (int) min( 100, round( $d['complete'] / $d['start'] * 100 ) ) : null, 'views' => $d['start'], 'comp' => $d['complete'] ];
    }
    /* Long ranges: one point per week (over ~2 months) or per month (over ~6 months), so a 3- or 12-month
       view reads as a trend instead of scattered daily dots. Compare mode stays daily (its windows are day-exact). */
    $grain = 'daily';
    if ( ! $cmp && count( $pts ) > 62 ) {
        $grain  = count( $pts ) > 190 ? 'monthly' : 'weekly';
        $groups = [];
        foreach ( $pts as $i => $d ) {
            $k = 'monthly' === $grain ? substr( $d['date'], 0, 7 ) : (string) intdiv( $i, 7 );
            if ( ! isset( $groups[ $k ] ) ) {
                $groups[ $k ] = [ 'date' => $d['date'], 'day' => 'monthly' === $grain ? date( 'M Y', strtotime( $d['date'] ) ) : 'Wk of ' . $d['day'], 'views' => 0, 'comp' => 0 ];
            }
            $groups[ $k ]['views'] += (int) $d['views'];
            $groups[ $k ]['comp']  += (int) $d['comp'];
        }
        $pts = [];
        foreach ( $groups as $g ) { $g['rate'] = $g['views'] > 0 ? (int) min( 100, round( $g['comp'] / $g['views'] * 100 ) ) : null; $pts[] = $g; }
    }
    $has   = count( array_filter( array_column( $pts, 'rate' ), fn( $r ) => $r !== null ) ) > 0;
    $n     = count( $pts );
    $maxi  = max( 1, $n - 1 );
    $who   = $ctx['form'] !== '' ? cfg_an_form_labels()[ $ctx['form'] ] : 'all forms';
    $xpos  = fn( $i ) => round( $i / $maxi * 600, 1 );
    ?>
    <div class="cfg-an-card" style="margin-bottom:20px;">
        <h3>Conversion Rate — <?= esc_html( $cmp ? 'before vs after' : $ctx['label'] ) ?> <span style="font-size:11px;font-weight:400;color:#9ca3af;text-transform:none;letter-spacing:0;">leads ÷ people who started, <?= esc_html( $who ) ?><?= 'daily' !== $grain ? ' · ' . esc_html( $grain ) . ' points' : '' ?></span></h3>
        <?php if ( ! $has ): ?>
        <p style="font-size:13px;color:#9ca3af;margin:0;">No form starts were recorded in this range, so no rate can be drawn. Leads are still counted in Daily Submissions.</p>
        <?php else: ?>
        <div style="position:relative;height:140px;margin-bottom:8px;">
            <svg viewBox="0 0 600 120" style="width:100%;height:100%;overflow:visible;" preserveAspectRatio="none">
                <?php if ( $cmp ):
                    $w = $cmp['windows'];
                    $idx = array_flip( array_column( $pts, 'date' ) );
                    $band = function ( $from, $to, $fill ) use ( $idx, $xpos, $maxi ) {
                        if ( ! isset( $idx[ $from ], $idx[ $to ] ) ) return;
                        $half = 300 / $maxi;
                        $x0 = max( 0, $xpos( $idx[ $from ] ) - $half ); $x1 = min( 600, $xpos( $idx[ $to ] ) + $half );
                        echo '<rect x="' . $x0 . '" y="0" width="' . max( 1, $x1 - $x0 ) . '" height="110" fill="' . $fill . '"/>';
                    };
                    $band( $w['before'][0], $w['before'][1], 'rgba(148,163,184,.16)' );
                    $band( $w['after'][0],  $w['after'][1],  'rgba(34,113,177,.09)' );
                    if ( isset( $idx[ $w['change_day'] ] ) ): $cx = $xpos( $idx[ $w['change_day'] ] ); ?>
                    <line x1="<?= $cx ?>" y1="0" x2="<?= $cx ?>" y2="110" stroke="#6366f1" stroke-width="2" stroke-dasharray="4 3"/>
                <?php endif; endif; ?>
                <?php foreach ( [ 0, 25, 50, 75, 100 ] as $pct ): $y = 110 - $pct * 1.1; ?>
                <line x1="0" y1="<?= $y ?>" x2="600" y2="<?= $y ?>" stroke="#f3f4f6" stroke-width="1"/>
                <?php endforeach; ?>
                <?php
                /* One connected line through every point that has data; quiet days/weeks don't break it. */
                $cur = [];
                foreach ( $pts as $i => $d ) {
                    if ( $d['rate'] !== null ) { $cur[] = $xpos( $i ) . ',' . round( 110 - min( 100, $d['rate'] ) * 1.1, 1 ); }
                }
                $segs = $cur ? [ $cur ] : [];
                foreach ( $segs as $seg ): if ( count( $seg ) < 2 ) continue; ?>
                <polyline points="<?= esc_attr( implode( ' ', $seg ) ) ?>" fill="none" stroke="#2271b1" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
                <?php endforeach; ?>
                <?php foreach ( $pts as $i => $d ):
                    if ( $d['rate'] === null ) continue; ?>
                <circle cx="<?= $xpos( $i ) ?>" cy="<?= round( 110 - min( 100, $d['rate'] ) * 1.1, 1 ) ?>" r="3.5" fill="#2271b1" stroke="#fff" stroke-width="1.5">
                    <title><?= esc_html( $d['day'] . ': ' . min( 100, $d['rate'] ) . '% (' . $d['comp'] . ' leads / ' . $d['views'] . ' started)' ) ?></title>
                </circle>
                <?php endforeach; ?>
            </svg>
            <div style="position:absolute;top:0;left:-32px;height:100%;display:flex;flex-direction:column;justify-content:space-between;font-size:10px;color:#9ca3af;pointer-events:none;">
                <span>100%</span><span>75%</span><span>50%</span><span>25%</span><span>0%</span>
            </div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:10px;color:#9ca3af;">
            <?php $mid = (int) floor( ( $n - 1 ) / 2 ); ?>
            <span><?= esc_html( $pts[0]['day'] ) ?></span>
            <?php if ( $n > 2 ): ?><span><?= esc_html( $pts[ $mid ]['day'] ) ?></span><?php endif; ?>
            <span><?= esc_html( $pts[ $n - 1 ]['day'] ) ?></span>
        </div>
        <?php if ( $cmp ): ?>
            <p class="cfg-an-legend" style="margin-top:8px;"><span class="sw before"></span> before <span class="sw day"></span> change day <span class="sw after"></span> after</p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}

/* ── Per-form step funnels (implant / aligner) ── */
function cfg_an_card_funnel( string $title, string $subtitle, array $rows, string $color, array $labels ): void {
    $max = max( 1, ! empty( $rows ) ? max( array_map( 'intval', array_column( $rows, 'cnt' ) ) ) : 1 );
    echo '<div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid ' . esc_attr( $color ) . ';">';
    echo '<div style="margin-bottom:18px;"><div style="font-size:15px;font-weight:700;color:' . esc_attr( $color ) . ';margin-bottom:3px;line-height:1.2;">' . esc_html( $title ) . '</div><div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">' . esc_html( $subtitle ) . '</div></div>';
    if ( empty( $rows ) ) {
        echo '<p style="font-size:13px;color:#9ca3af;margin:0;">No data yet for this journey in the selected range.</p>';
    } else {
        foreach ( $rows as $row ) {
            $lbl = $labels[ $row['step_key'] ] ?? $row['step_key'];
            $cnt = (int) $row['cnt'];
            $pct = round( $cnt / $max * 100 );
            $is0 = $cnt === 0;
            echo '<div class="cfg-src-row" style="align-items:center;">';
            echo '<span class="cfg-an-steplbl" style="color:' . ( $is0 ? '#cbd5e1' : '#374151' ) . ';">' . esc_html( $lbl ) . '</span>';
            echo '<div class="cfg-src-bar-bg" style="flex:1;"><div class="cfg-src-bar-fill" style="width:' . max( $pct, 2 ) . '%;background:' . esc_attr( $color ) . ';opacity:' . ( $is0 ? '0.18' : '1' ) . ';"></div></div>';
            echo '<span style="font-size:13px;font-weight:' . ( $is0 ? '500' : '600' ) . ';color:' . ( $is0 ? '#cbd5e1' : '#1d2327' ) . ';width:32px;text-align:right;flex-shrink:0;">' . $cnt . '</span>';
            echo '</div>';
        }
    }
    echo '</div>';
}

function cfg_an_card_dropoff( string $title, string $subtitle, array $rows, array $labels ): void {
    $total = array_sum( array_column( $rows, 'drop_offs' ) );
    $max   = max( 1, ! empty( $rows ) ? max( array_map( 'intval', array_column( $rows, 'drop_offs' ) ) ) : 1 );
    echo '<div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid #f87171;">';
    echo '<div style="margin-bottom:18px;"><div style="font-size:15px;font-weight:700;color:#dc2626;margin-bottom:3px;line-height:1.2;">' . esc_html( $title ) . '</div><div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">' . esc_html( $subtitle ) . '</div></div>';
    if ( $total === 0 ) {
        echo '<p style="font-size:13px;color:#9ca3af;margin:0 0 14px;">No drop-offs yet — when a visitor leaves the form without completing, the last step they reached will be tracked here.</p>';
    } else {
        echo '<p style="font-size:12.5px;color:#6b7280;margin:0 0 16px;"><strong style="color:#1d2327;font-size:14px;">' . (int) $total . '</strong> session' . ( $total !== 1 ? 's' : '' ) . ' left without completing.</p>';
    }
    foreach ( $rows as $row ) {
        $n     = (int) $row['drop_offs'];
        $lbl   = $labels[ $row['step_key'] ] ?? $row['step_key'];
        $share = $total > 0 ? round( $n / $total * 100 ) : 0;
        $barW  = round( $n / $max * 100 );
        $is0   = $n === 0;
        $color = $is0 ? '#cbd5e1' : ( $share >= 30 ? '#dc2626' : ( $share >= 15 ? '#f59e0b' : '#6b7280' ) );
        echo '<div class="cfg-src-row" style="align-items:center;">';
        echo '<span class="cfg-an-steplbl" style="color:' . ( $is0 ? '#cbd5e1' : '#374151' ) . ';">' . esc_html( $lbl ) . '</span>';
        echo '<div class="cfg-src-bar-bg" style="flex:1;"><div class="cfg-src-bar-fill" style="width:' . max( $barW, 2 ) . '%;background:' . $color . ';opacity:' . ( $is0 ? '0.18' : '1' ) . ';"></div></div>';
        echo '<span style="font-size:13px;font-weight:' . ( $is0 ? '500' : '700' ) . ';color:' . $color . ';width:38px;text-align:right;flex-shrink:0;">' . (int) $share . '%</span>';
        echo '<span style="font-size:11px;color:#9ca3af;width:48px;text-align:right;flex-shrink:0;">' . $n . ' left</span>';
        echo '</div>';
    }
    echo '</div>';
}

function cfg_an_landing_help( string $ft ): void {
    $what = $ft === 'implant' ? 'the estimator' : 'the aligner quiz';
    $eg   = $ft === 'implant' ? '' : ' (e.g. the Invisalign page)';
    ?>
    <div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid #6366f1;background:#f8fafc;">
        <div style="font-size:15px;font-weight:700;color:#6366f1;margin-bottom:3px;">Funnel — Visitors from Landing Page</div>
        <div style="font-size:11.5px;color:#9ca3af;margin-bottom:14px;">Landing pages are configured, but no landing-page visits have been tracked yet in this range.</div>
        <div style="font-size:12.5px;color:#475569;background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:12px 14px;line-height:1.6;">
            <strong>Troubleshooting:</strong><br>
            1. Visit the configured landing page<?= esc_html( $eg ) ?> <em>in the same browser tab</em>, then click through to <?= esc_html( $what ) ?>. Tabs don't share session storage.<br>
            2. View page source on the landing page and look for <code>&lt;!-- CFG Landing Tracker --&gt;</code> — it shows what the tracker sees.<br>
            3. Make sure the landing page is NOT the same page as <?= esc_html( $what ) ?> (they should be separate pages).<br>
            4. Try in an incognito window if you've been testing — your old session may still be marked as "direct".
        </div>
    </div>
    <?php
}

function cfg_an_step_cards( array $ctx ): void {
    $ft     = $ctx['form'];
    $labels = $ft === 'implant' ? cfg_an_imp_labels() : cfg_an_alg_labels();
    $color  = $ft === 'implant' ? '#0891b2' : '#7c3aed';
    $name   = $ft === 'implant' ? 'the implant estimator' : 'the aligner quiz';
    $short  = $ft === 'implant' ? 'estimator' : 'quiz';
    $cmp    = $ctx['cmp'];

    if ( $cmp ) {
        $w  = $cmp['windows'];
        $FB = cfg_an_step_funnels( $ft, $w['before'][0], $w['before'][1] );
        $FA = cfg_an_step_funnels( $ft, $w['after'][0],  $w['after'][1] );
        $sides = [ [ $FB, $ctx['blabel'] ], [ $FA, $ctx['alabel'] ] ];
        if ( $FB['has_landing'] || $FA['has_landing'] ) {
            echo '<div class="cfg-an-grid cfg-an-pair">';
            foreach ( $sides as [ $F, $lbl ] ) cfg_an_card_funnel( 'Funnel — Visitors from Landing Page · ' . $lbl, 'Visitors arriving from a configured marketing page.', $F['via'], '#6366f1', $labels );
            echo '</div>';
        }
        echo '<div class="cfg-an-grid cfg-an-pair">';
        foreach ( $sides as [ $F, $lbl ] ) cfg_an_card_funnel( 'Funnel — Direct Visitors · ' . $lbl, ( $F['has_landing'] ? 'Visitors who reached the ' . $short . ' without going through a configured landing page.' : 'Every visitor who reached ' . $name . '.' ), $F['direct'], $color, $labels );
        echo '</div><div class="cfg-an-grid cfg-an-pair">';
        foreach ( $sides as [ $F, $lbl ] ) cfg_an_card_dropoff( 'Drop-off Points · ' . $lbl, 'Of people who answered at least one question, the last step they reached before leaving ' . $name . '.', $F['exits'], $labels );
        echo '</div>';
        return;
    }

    $F = cfg_an_step_funnels( $ft, $ctx['range']['from'], $ctx['range']['to'] );
    $L = $ctx['label'];
    if ( $F['landing_configured'] ) {
        if ( $F['has_landing'] ) {
            cfg_an_card_funnel( 'Funnel — Visitors from Landing Page', 'How visitors arriving from a configured marketing page move through ' . $name . '. ' . $L . '.', $F['via'], '#6366f1', $labels );
        } else {
            cfg_an_landing_help( $ft );
        }
    }
    cfg_an_card_funnel( 'Funnel — Direct Visitors',
        ( $F['has_landing'] ? 'Visitors who reached the ' . $short . ' without going through a configured landing page. ' : 'Every visitor who reached ' . $name . '. ' ) . $L . '.',
        $F['direct'], $color, $labels );
    cfg_an_card_dropoff( 'Drop-off Points', 'Of people who answered at least one question, the last step they reached before leaving ' . $name . '. ' . $L . '.', $F['exits'], $labels );
}

/* ── Contact form card ── */
function cfg_an_contact_card( array $ctx ): void {
    $sides = $ctx['cmp'] ? [ [ $ctx['B'], $ctx['blabel'] ], [ $ctx['A'], $ctx['alabel'] ] ] : [ [ $ctx['D'], '' ] ];
    ?>
    <div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid #2271b1;">
        <div style="margin-bottom:18px;"><div style="font-size:15px;font-weight:700;color:#2271b1;margin-bottom:3px;line-height:1.2;">Contact Form Conversion</div><div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">Visitors who reached the form, started filling, and submitted. <?= esc_html( $ctx['cmp'] ? 'Before vs after.' : $ctx['label'] . '.' ) ?></div></div>
        <?php foreach ( $sides as [ $D, $lbl ] ):
            $v = $D['cr']['contact']['view'] ?? 0; $st = $D['cr']['contact']['start'] ?? 0; $cp = $D['cr']['contact']['complete'] ?? 0;
            $rate = $st > 0 ? round( $cp / $st * 100 ) : null; ?>
            <?php if ( $lbl !== '' ): ?><div style="font-size:10.5px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.07em;margin:6px 0 8px;"><?= esc_html( $lbl ) ?></div><?php endif; ?>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:14px;">
                <div style="background:#f8fafc;border-radius:10px;padding:16px;text-align:center;">
                    <div style="font-size:24px;font-weight:700;color:#1d2327;line-height:1;"><?= (int) $v ?></div>
                    <div style="font-size:10px;font-weight:600;color:#9ca3af;margin-top:6px;text-transform:uppercase;letter-spacing:.07em;">Page Loaded</div>
                </div>
                <div style="background:#f8fafc;border-radius:10px;padding:16px;text-align:center;">
                    <div style="font-size:24px;font-weight:700;color:#1d2327;line-height:1;"><?= (int) $st ?></div>
                    <div style="font-size:10px;font-weight:600;color:#9ca3af;margin-top:6px;text-transform:uppercase;letter-spacing:.07em;">Started Filling</div>
                </div>
                <div style="background:#eff6ff;border-radius:10px;padding:16px;text-align:center;">
                    <div style="font-size:24px;font-weight:700;color:#2271b1;line-height:1;"><?= (int) $cp ?></div>
                    <div style="font-size:10px;font-weight:600;color:#93c5fd;margin-top:6px;text-transform:uppercase;letter-spacing:.07em;">Submitted</div>
                </div>
            </div>
            <?php if ( $rate !== null && $cp > $st ): ?>
            <div style="font-size:13px;color:#92400e;background:#fffbeb;border-radius:6px;padding:8px 12px;margin-bottom:10px;">No reliable rate for this period: <?= (int) $cp ?> leads came in, but only <?= (int) $st ?> people were recorded starting the form, so some starts weren't tracked. The lead count is complete.</div>
            <?php elseif ( $rate !== null ): ?>
            <div style="font-size:13px;color:#374151;margin-bottom:10px;">Conversion rate: <strong style="color:<?= $rate >= 50 ? '#16a34a' : ( $rate >= 25 ? '#f59e0b' : '#dc2626' ) ?>;"><?= (int) $rate ?>%</strong> · <?= (int) $cp ?> of <?= (int) $st ?> people who started filling submitted</div>
            <?php elseif ( $cp > 0 ): ?>
            <div style="font-size:13px;color:#9ca3af;margin-bottom:10px;">No rate: form starts weren't recorded in this period. The <?= (int) $cp ?> leads are still counted.</div>
            <?php else: ?>
            <div style="font-size:13px;color:#9ca3af;margin-bottom:10px;">No leads in this period.</div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php
}

/* ═══════════════════════════════════════════════════════════════
   Styles for what this file adds (the base .cfg-an-* card styles live
   with the settings page). Printed inside the AJAX body, so they come
   along with every refresh.
   ═══════════════════════════════════════════════════════════════ */
function cfg_an_styles(): void {
    ?>
    <style>
    .cfg-an-tabnav{display:inline-flex;gap:2px;background:#f1f5f9;border-radius:10px;padding:4px;margin-bottom:22px;flex-wrap:wrap;}
    .cfg-an-tabnav a{background:transparent;border:none;padding:9px 18px;font-size:13px;font-weight:600;color:#64748b;cursor:pointer;border-radius:7px;text-decoration:none;display:inline-flex;align-items:center;gap:6px;transition:background .15s,color .15s,box-shadow .15s;}
    .cfg-an-tabnav a:hover{color:#1d2327;background:rgba(255,255,255,.55);}
    .cfg-an-tabnav a.active{background:#fff;color:#2271b1;box-shadow:0 1px 3px rgba(0,0,0,.08);}
    .cfg-an-tabnav a:focus-visible{outline:2px solid #2271b1;outline-offset:1px;}
    .cfg-an-failed{background:#fffbeb !important;border-color:#fde68a !important;color:#92400e;font-size:13px;}
    .cfg-an-steplbl{width:280px;flex-shrink:0;font-size:12px;line-height:1.4;}
    .cfg-an-pair{margin-bottom:0;}
    .cfg-an-pair > .cfg-an-card{margin-bottom:20px !important;}
    .cfg-an-pair .cfg-an-steplbl{width:170px;}
    /* daily chart: compare windows + change markers */
    .cfg-bar-col.win-before{background:rgba(148,163,184,.18);}
    .cfg-bar-col.win-after{background:rgba(34,113,177,.10);}
    .cfg-bar-col.win-day{background:rgba(99,102,241,.25);}
    .cfg-an-mark{position:absolute;top:-6px;bottom:0;left:50%;width:2px;margin-left:-1px;background:#6366f1;z-index:2;}
    .cfg-an-mark:before{content:"";position:absolute;top:-4px;left:-2px;width:6px;height:6px;border-radius:50%;background:#6366f1;}
    .cfg-an-legend{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:11px;color:#9ca3af;}
    .cfg-an-legend .sw{display:inline-block;width:10px;height:10px;border-radius:3px;}
    .cfg-an-legend .sw.before{background:rgba(148,163,184,.55);} .cfg-an-legend .sw.after{background:rgba(34,113,177,.35);}
    .cfg-an-legend .sw.day{background:rgba(99,102,241,.55);} .cfg-an-legend .sw.mark{background:#6366f1;width:3px;height:12px;border-radius:2px;}
    /* before / after cells */
    .cfg-an-ba{width:100%;border-collapse:collapse;font-size:12.5px;font-variant-numeric:tabular-nums;}
    .cfg-an-ba th,.cfg-an-ba td{text-align:right;padding:7px 6px;border-bottom:1px solid #f3f4f6;}
    .cfg-an-ba thead th{font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#9ca3af;}
    .cfg-an-ba th[scope=row]{text-align:left;font-weight:500;color:#374151;}
    .cfg-an-ba td span{color:#9ca3af;font-size:11px;}
    .cfg-an-ba .dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:7px;}
    .cfg-an-ba2{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;}
    .cfg-an-ba2 > div{background:#f8fafc;border-radius:9px;padding:10px 12px;}
    .cfg-an-ba2 .k{display:block;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#9ca3af;margin-bottom:3px;}
    .cfg-an-ba2 b{font-size:18px;display:block;line-height:1.2;}
    .cfg-an-ba2 small{display:block;font-size:11px;color:#6b7280;margin-top:2px;}
    .cfg-an-d{font-weight:600;font-size:12px;}
    .cfg-an-d.tone-good{color:#15803d;} .cfg-an-d.tone-bad{color:#b91c1c;} .cfg-an-d.tone-flat{color:#9ca3af;}

    /* Change history (same look as AutoShippers Forms, blue accent) */
    .cfg-ch-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;}
    .cfg-ch-help{margin-top:8px;font-size:12px;color:#4b5563;max-width:760px;}
    .cfg-ch-help > summary{cursor:pointer;color:#2271b1;font-weight:600;font-size:12px;}
    .cfg-ch-help > summary:focus-visible{outline:2px solid #2271b1;outline-offset:2px;}
    .cfg-ch-help > div{background:#f8fafc;border-radius:9px;padding:12px 14px;margin-top:8px;line-height:1.6;}
    .cfg-ch-help p{margin:0 0 8px;} .cfg-ch-help p:last-child{margin:0;}
    .cfg-ch-help ul{margin:4px 0 10px;padding:0;list-style:none;display:grid;gap:5px;}
    .cfg-ch-help li .cfg-ch-badge{min-width:150px;text-align:center;margin-right:8px;}
    .cfg-ch-list{margin-top:14px;border-left:2px solid #f1f5f9;padding-left:0;}
    .cfg-ch-row{border-bottom:1px solid #f1f5f9;}
    .cfg-ch-row:last-child{border-bottom:0;}
    .cfg-ch-row.is-comparing{background:#eff6ff;border-left:3px solid #2271b1;margin-left:-2px;}
    .cfg-ch-row > summary{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:11px 10px;cursor:pointer;font-size:12.5px;list-style:none;}
    .cfg-ch-row > summary::-webkit-details-marker{display:none;}
    .cfg-ch-row > summary:before{content:"";width:7px;height:7px;border-radius:50%;background:#9ca3af;flex-shrink:0;margin-left:-13px;outline:3px solid #fff;}
    .cfg-ch-row[open] > summary:before,.cfg-ch-row.is-comparing > summary:before{background:#2271b1;}
    .cfg-ch-row > summary:hover{background:#f8fafc;}
    .cfg-ch-row > summary:focus-visible{outline:2px solid #2271b1;outline-offset:-2px;}
    .cfg-ch-row .date{color:#9ca3af;width:84px;flex-shrink:0;font-variant-numeric:tabular-nums;}
    .cfg-ch-row .title{font-weight:600;color:#111827;flex:1;min-width:170px;}
    .cfg-ch-row .where{color:#9ca3af;font-size:11px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
    .cfg-ch-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;letter-spacing:.03em;background:#f1f5f9;color:#4b5563;white-space:nowrap;}
    .cfg-ch-badge.type{background:#eef2ff;color:#4338ca;}
    .cfg-ch-badge.tone-good{background:#dcfce7;color:#15803d;}
    .cfg-ch-badge.tone-bad{background:#fee2e2;color:#b91c1c;}
    .cfg-ch-badge.tone-flat{background:#f1f5f9;color:#4b5563;}
    .cfg-ch-badge.tone-muted{background:#f8fafc;color:#9ca3af;}
    .cfg-ch-body{padding:2px 10px 16px 26px;font-size:12.5px;color:#4b5563;}
    .cfg-ch-ba{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:10px;}
    .cfg-ch-ba .k{display:block;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#9ca3af;margin-bottom:2px;}
    .cfg-ch-ba p{margin:0;white-space:pre-wrap;color:#111827;}
    .cfg-ch-det{margin:0 0 8px;white-space:pre-wrap;}
    .cfg-ch-meta{margin:0 0 10px;font-size:11px;color:#9ca3af;}
    .cfg-ch-rowactions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
    .cfg-ch-rowactions form{display:inline;}
    .cfg-ch-rowactions .delete{color:#b91c1c;}
    .cfg-ch-warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:8px;padding:9px 12px;font-size:12px;margin:12px 0;}
    .cfg-ch-form{background:#f8fafc;border:1px solid #e8eaed;border-radius:10px;padding:16px 18px;margin:12px 0;}
    .cfg-ch-form[hidden]{display:none;}
    .cfg-ch-form .grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;}
    .cfg-ch-form .grid.two{grid-template-columns:1fr 1fr;}
    .cfg-ch-form p{margin:0 0 12px;}
    .cfg-ch-form label{display:block;font-size:10.5px;font-weight:700;color:#4b5563;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;}
    .cfg-ch-form label .hint{text-transform:none;letter-spacing:0;font-weight:400;color:#9ca3af;}
    .cfg-ch-form input[type=text],.cfg-ch-form input[type=datetime-local],.cfg-ch-form select,.cfg-ch-form textarea{width:100%;max-width:none;font-size:13px;border:1px solid #d7dbe0;border-radius:8px;padding:6px 9px;background:#fff;}
    .cfg-ch-form :is(input,select,textarea):focus-visible{outline:2px solid #2271b1;outline-offset:0;border-color:#2271b1;}
    .cfg-ch-form .submit{margin:4px 0 0;padding:0;display:flex;gap:8px;}
    .cfg-ch-compare{border-color:#93c5fd !important;box-shadow:0 0 0 3px #eff6ff !important;margin-bottom:20px;}
    .cfg-ch-cmp-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:14px;}
    .cfg-ch-cmp-title{font-size:15px;font-weight:700;color:#111827;}
    .cfg-ch-cmp-sub{font-size:11.5px;color:#9ca3af;max-width:620px;line-height:1.6;margin-top:2px;}
    .cfg-ch-cmp-actions{display:flex;align-items:center;gap:8px;}
    .cfg-ch-winpick{display:inline-flex;gap:2px;background:#f8fafc;padding:2px;border-radius:9px;}
    .cfg-ch-winpick a{font-size:11.5px;padding:4px 10px;border-radius:7px;color:#4b5563;text-decoration:none;}
    .cfg-ch-winpick a.active{background:#2271b1;color:#fff;font-weight:600;}
    .cfg-ch-winpick a:focus-visible{outline:2px solid #2271b1;}
    .cfg-ch-verdict{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;border-radius:9px;padding:11px 15px;font-size:13px;margin-bottom:14px;}
    .cfg-ch-verdict strong{font-size:14px;}
    .cfg-ch-verdict span{font-size:12px;opacity:.9;}
    .cfg-ch-verdict.tone-good{background:#dcfce7;color:#14532d;}
    .cfg-ch-verdict.tone-bad{background:#fee2e2;color:#7f1d1d;}
    .cfg-ch-verdict.tone-flat{background:#f1f5f9;color:#334155;}
    .cfg-ch-verdict.tone-muted{background:#f8fafc;color:#4b5563;}
    .cfg-ch-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px;}
    .cfg-ch-stat{background:#f8fafc;border-radius:10px;padding:13px 15px;}
    .cfg-ch-stat .lbl{font-size:10px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;}
    .cfg-ch-stat .nums{display:flex;align-items:baseline;gap:6px;margin-top:7px;font-variant-numeric:tabular-nums;}
    .cfg-ch-stat .b{font-size:15px;color:#9ca3af;font-weight:600;}
    .cfg-ch-stat .arrow{color:#cbd5e1;font-size:11px;}
    .cfg-ch-stat .a{font-size:22px;font-weight:700;color:#111827;}
    .cfg-ch-stat .delta{font-size:11px;font-weight:600;margin-top:3px;}
    .cfg-ch-stat .delta.tone-good{color:#15803d;} .cfg-ch-stat .delta.tone-bad{color:#b91c1c;} .cfg-ch-stat .delta.tone-flat{color:#9ca3af;}
    .cfg-ch-stat.hero{background:#eff6ff;box-shadow:inset 0 0 0 1.5px #93c5fd;}
    .cfg-ch-stat.hero .a{color:#2271b1;}
    .cfg-ch-funnel{width:100%;border-collapse:collapse;font-size:12.5px;font-variant-numeric:tabular-nums;}
    .cfg-ch-funnel th,.cfg-ch-funnel td{text-align:right;padding:8px 10px;border-bottom:1px solid #f1f5f9;}
    .cfg-ch-funnel thead th{font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#9ca3af;}
    .cfg-ch-funnel thead th:first-child{text-align:left;}
    .cfg-ch-funnel thead th .sub{display:block;font-size:9.5px;font-weight:500;text-transform:none;letter-spacing:0;color:#b6bcc6;margin-top:1px;}
    .cfg-ch-funnel td b{color:#111827;font-weight:700;}
    .cfg-ch-funnel th[scope=row]{text-align:left;font-weight:500;color:#111827;}
    .cfg-ch-funnel td.tone-good{color:#15803d;font-weight:600;}
    .cfg-ch-funnel td.tone-bad{color:#b91c1c;font-weight:600;}
    .cfg-ch-funnel td.tone-flat{color:#9ca3af;}
    .cfg-ch-caveat{font-size:11px;color:#9ca3af;margin:14px 0 0;line-height:1.6;}
    .cfg-ch-plain{font-size:12.5px;color:#4b5563;margin:-6px 0 14px;line-height:1.6;max-width:760px;}
    @media (max-width:782px){
      .cfg-an-grid{grid-template-columns:1fr !important;}
      .cfg-an-full{grid-column:auto !important;}
      .cfg-an-steplbl,.cfg-an-pair .cfg-an-steplbl{width:120px;}
      .cfg-ch-stats{grid-template-columns:1fr 1fr;}
      .cfg-ch-ba,.cfg-ch-form .grid,.cfg-ch-form .grid.two,.cfg-an-ba2{grid-template-columns:1fr;}
      .cfg-ch-row .date{width:auto;}
      .cfg-ch-row .where{max-width:100%;}
      .cfg-ch-body{padding-left:14px;}
      .cfg-ch-cmp-actions{width:100%;justify-content:space-between;}
      .cfg-ch-funnel th,.cfg-ch-funnel td{padding:7px 4px;}
    }
    </style>
    <?php
}
