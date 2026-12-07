<?php
/**
 * Plugin Name: Contact Form + GoHighLevel
 * Plugin URI: https://upwork.com/freelancers/adelsherif8
 * Description: Fully customizable contact form with GoHighLevel CRM integration. Use shortcode [contact_form_ghl].
 * Version:     2.6.55
 * Author:      Adel Emad
 * Author URI:  https://upwork.com/freelancers/adelsherif8
 * License:     GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'CFG_SLUG',   'contact-form-ghl' );
define( 'CFG_OPTION', 'cfg_settings' );
define( 'CFG_ENTRIES_DB_VER', '1.0' );
define( 'CFG_EVENTS_DB_VER',  '1.1' );

// ═══════════════════════════════════════════════════════════════
//  DATABASE — ENTRIES TABLE
// ═══════════════════════════════════════════════════════════════
register_activation_hook( __FILE__, 'cfg_create_entries_table' );

function cfg_create_entries_table() {
    global $wpdb;
    $table           = $wpdb->prefix . 'cfg_entries';
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        form_type   VARCHAR(20)  NOT NULL DEFAULT 'contact',
        first_name  VARCHAR(100) NOT NULL DEFAULT '',
        last_name   VARCHAR(100) NOT NULL DEFAULT '',
        email       VARCHAR(200) NOT NULL DEFAULT '',
        phone       VARCHAR(50)  NOT NULL DEFAULT '',
        meta        LONGTEXT,
        ghl_status  VARCHAR(10)  NOT NULL DEFAULT 'ok',
        created_at  DATETIME     NOT NULL,
        PRIMARY KEY (id)
    ) {$charset_collate};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    update_option( 'cfg_entries_db_version', CFG_ENTRIES_DB_VER );
}

// Auto-create on plugin update without re-activation
add_action( 'plugins_loaded', function () {
    if ( get_option( 'cfg_entries_db_version' ) !== CFG_ENTRIES_DB_VER ) {
        cfg_create_entries_table();
    }
    if ( get_option( 'cfg_events_db_version' ) !== CFG_EVENTS_DB_VER ) {
        cfg_create_events_table();
    }
    // Migration v2: add 'not-removed' option to time-missing questions if absent
    if ( ! get_option( 'cfg_mig_not_removed_v2' ) ) {
        $s = get_option( CFG_OPTION, [] );
        $changed = false;
        foreach ( [ 'imp_single_qs' => 'timeMissing', 'imp_multi_qs' => 'timeMissingMult' ] as $qkey => $field ) {
            if ( empty( $s[ $qkey ] ) ) continue;
            $qs = json_decode( $s[ $qkey ], true );
            if ( ! is_array( $qs ) ) continue;
            $qchanged = false;
            foreach ( $qs as &$q ) {
                if ( ( $q['field'] ?? '' ) !== $field ) continue;
                $vals = array_column( $q['opts'] ?? [], 'val' );
                if ( in_array( 'not-removed', $vals, true ) ) continue;
                $label = $field === 'timeMissing' ? "Tooth hasn't been removed yet" : "Teeth haven't been removed yet";
                array_unshift( $q['opts'], [ 'val' => 'not-removed', 'label' => $label, 'sub' => '' ] );
                $qchanged = true;
            }
            unset( $q );
            if ( $qchanged ) { $s[ $qkey ] = wp_json_encode( $qs, JSON_UNESCAPED_UNICODE ); $changed = true; }
        }
        if ( $changed ) update_option( CFG_OPTION, $s );
        update_option( 'cfg_mig_not_removed_v2', '1' );
    }
    // Migration: add required:true to all stored questions that lack the field
    if ( ! get_option( 'cfg_mig_required_v1' ) ) {
        $s = get_option( CFG_OPTION, [] );
        $changed = false;
        foreach ( [ 'imp_single_qs', 'imp_multi_qs', 'imp_arch_qs' ] as $qkey ) {
            if ( empty( $s[ $qkey ] ) ) continue;
            $qs = json_decode( $s[ $qkey ], true );
            if ( ! is_array( $qs ) ) continue;
            $qchanged = false;
            foreach ( $qs as &$q ) {
                if ( ! array_key_exists( 'required', $q ) ) { $q['required'] = true; $qchanged = true; }
            }
            unset( $q );
            if ( $qchanged ) { $s[ $qkey ] = wp_json_encode( $qs, JSON_UNESCAPED_UNICODE ); $changed = true; }
        }
        if ( ! empty( $s['imp_ins_q'] ) ) {
            $ins = json_decode( $s['imp_ins_q'], true );
            if ( is_array( $ins ) && ! array_key_exists( 'required', $ins ) ) {
                $ins['required'] = true;
                $s['imp_ins_q']  = wp_json_encode( $ins, JSON_UNESCAPED_UNICODE );
                $changed = true;
            }
        }
        if ( $changed ) update_option( CFG_OPTION, $s );
        update_option( 'cfg_mig_required_v1', '1' );
    }
}, 20 );

// ═══════════════════════════════════════════════════════════════
//  DATABASE — EVENTS TABLE (view/start/step/complete tracking)
// ═══════════════════════════════════════════════════════════════
register_activation_hook( __FILE__, 'cfg_create_events_table' );

function cfg_create_events_table() {
    global $wpdb;
    $table           = $wpdb->prefix . 'cfg_events';
    $charset_collate = $wpdb->get_charset_collate();
    // Plain CREATE TABLE (not IF NOT EXISTS) so dbDelta can diff it and ALTER existing installs.
    $sql = "CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        form_type  VARCHAR(20)  NOT NULL DEFAULT '',
        event_type VARCHAR(20)  NOT NULL DEFAULT '',
        step_key   VARCHAR(100) NOT NULL DEFAULT '',
        session_id VARCHAR(64)  NOT NULL DEFAULT '',
        page_id    BIGINT UNSIGNED NOT NULL DEFAULT 0,
        page_url   VARCHAR(500) NOT NULL DEFAULT '',
        created_at DATETIME     NOT NULL,
        PRIMARY KEY  (id),
        KEY idx_form_event (form_type,event_type,created_at),
        KEY idx_session (session_id,form_type),
        KEY idx_page (page_id,event_type,created_at)
    ) {$charset_collate};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    update_option( 'cfg_events_db_version', CFG_EVENTS_DB_VER );
}

// ═══════════════════════════════════════════════════════════════
//  AUTO-UPDATE FROM GITHUB
// ═══════════════════════════════════════════════════════════════
require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';
$cfg_update_checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
    'https://github.com/adelsherif8/contact-form-ghl/',
    __FILE__,
    'contact-form-ghl'
);
$cfg_update_checker->getVcsApi()->enableReleaseAssets();
$cfg_update_checker->addResultFilter( function( $info ) {
    $icon = 'https://raw.githubusercontent.com/adelsherif8/contact-form-ghl/main/logo.svg';
    $info->icons = [ 'svg' => $icon, '1x' => $icon, '2x' => $icon ];
    return $info;
} );

// ═══════════════════════════════════════════════════════════════
//  DEFAULTS
// ═══════════════════════════════════════════════════════════════
function cfg_defaults() {
    return [
        // ── GHL ─────────────────────────────────────────────────────────
        'ghl_api_key'            => '',
        'ghl_location_id'        => '',

        // ── Security / Spam ──────────────────────────────────────────────
        'spam_honeypot'          => '1',
        'spam_recaptcha_site'    => '',
        'spam_recaptcha_secret'  => '',

        // ── Shared Design ────────────────────────────────────────────────
        'primary_color'          => '#2563eb',
        'bg_color'               => '#ffffff',
        'text_color'             => '#111827',
        'muted_color'            => '#6b7280',
        'border_color'           => '#e5e7eb',
        'font_family'            => 'system',
        'custom_font_url'        => '',
        'custom_font_name'       => '',
        'font_weight_normal'     => '400',
        'font_weight_bold'       => '600',
        'card_radius'            => '6',
        'input_radius'           => '4',
        'btn_radius'             => '4',
        'card_border'            => '1',
        'card_shadow'            => '1',
        'btn_hover_bg_color'     => '',
        'btn_hover_text_color'   => '',
        'page_top_padding'       => '7',

        // ── Contact Form ─────────────────────────────────────────────────
        'show_hero'              => '1',
        'hero_eyebrow'           => 'Book an Appointment',
        'hero_heading'           => 'Request an Appointment',
        'hero_subheading'        => 'Fill out the form below and our team will reach out to confirm your appointment by text.',
        'hero_bg_color'          => '#f4f4f5',
        'hero_heading_color'     => '',
        'hero_subtext_color'     => '',
        'req_first_name'         => '1',
        'req_last_name'          => '1',
        'req_email'              => '1',
        'req_phone'              => '1',
        'req_treatment'          => '1',
        'show_treatment'         => '1',
        'req_patient_type'       => '1',
        'show_patient_type'      => '1',
        'show_terms'             => '1',
        'show_back_link'         => '1',
        'phone_number'           => '(661) 259-4474',
        'btn_text'               => 'Text Me to Confirm',
        'terms_text'             => 'By submitting this form you agree to be contacted via text or phone regarding your appointment request. Standard message rates may apply.',
        'success_redirect_url'   => '',
        'contact_landing_pages'  => [],
        'success_msg'            => "Thank you! We'll be in touch shortly to confirm your appointment.",
        'back_link_text'         => '← Other ways to book',
        'back_link_url'          => '/booking-method',
        'treatment_options'      => "General Dentistry\nWhitening\nRoot Canal\nTeeth Alignment / Straightening\nEmergency Service\nCrowns / Caps\nDental Implant\nTeeth Cleaning\nTeeth Extraction",

        // ── Booking Method Page ──────────────────────────────────────────
        'bm_show_hero'           => '1',
        'bm_hero_eyebrow'        => 'Book an Appointment',
        'bm_hero_heading'        => 'We Are Here to Help',
        'bm_hero_subheading'     => "Choose the most convenient way to reach us and we'll get you scheduled as quickly as possible.",
        'bm_hero_bg_color'       => '#f4f4f5',
        'bm_hero_heading_color'  => '',
        'bm_hero_subtext_color'  => '',
        // Card 1 – Call
        'bm_card1_eyebrow'       => 'Call Us',
        'bm_card1_heading'       => 'Speak With Our Team',
        'bm_card1_body'          => 'Call us directly and one of our friendly team members will help you find the perfect appointment time.',
        'bm_card1_btn_text'      => '(661) 259-4474',
        'bm_card1_btn_url'       => 'tel:+16612594474',
        'bm_card1_icon'          => 'phone',
        // Card 2 – Text
        'bm_card2_eyebrow'       => 'Text Us',
        'bm_card2_heading'       => 'Book Via Text',
        'bm_card2_body'          => "Prefer to text? Fill out a quick form and we'll reach out to confirm your appointment by text.",
        'bm_card2_btn_text'      => 'Text to Book',
        'bm_card2_btn_url'       => '/contact-form',
        'bm_card2_icon'          => 'message',
        // Card 3 – optional
        'bm_show_card3'          => '0',
        'bm_card3_eyebrow'       => '',
        'bm_card3_heading'       => '',
        'bm_card3_body'          => '',
        'bm_card3_btn_text'      => '',
        'bm_card3_btn_url'       => '',
        'bm_card3_icon'          => 'mail',
        // Card 4 – optional
        'bm_show_card4'          => '0',
        'bm_card4_eyebrow'       => '',
        'bm_card4_heading'       => '',
        'bm_card4_body'          => '',
        'bm_card4_btn_text'      => '',
        'bm_card4_btn_url'       => '',
        'bm_card4_icon'          => 'map',
        // CTA strip
        'bm_show_cta'            => '1',
        'bm_cta_bg_color'        => '#2563eb',
        'bm_cta_heading'         => 'Questions Before You Book?',
        'bm_cta_body'            => 'Our team is happy to answer any questions about treatments, insurance, or what to expect during your visit.',
        'bm_cta_btn1_text'       => 'View FAQs',
        'bm_cta_btn1_url'        => '/faq',
        'bm_cta_btn2_text'       => '(661) 259-4474',
        'bm_cta_btn2_url'        => 'tel:+16612594474',

        // ── Thank You Page ───────────────────────────────────────────────
        'ty_eyebrow'             => 'Appointment Request',
        'ty_heading_line1'       => 'Thank you for',
        'ty_heading_line2'       => 'your request.',
        'ty_body'                => 'We will contact you in the next 24 hours to answer any questions or confirm your appointment. We appreciate your time.',
        'ty_social_show'         => '1',
        'ty_social_platform'     => 'instagram',
        'ty_social_label'        => 'Check out our Instagram',
        'ty_social_handle'       => '@yourpractice',
        'ty_social_url'          => '',
        'ty_image_url'           => '',
        'ty_image_alt'           => 'Our practice',
        'ty_show_image'          => '1',
        'ty_bg_color'            => '#ffffff',

        // ── Aligner / Quiz Form ──────────────────────────────────────────
        'alg_bg_color'            => '#ffffff',
        'alg_accent_color'        => '#C9A84C',
        'alg_success_url'         => '',
        'alg_hide_page_header'    => '0',
        'alg_page_top_padding'    => '3',
        'alg_page_bottom_padding' => '3',
        'alg_landing_pages'       => [],
        'alg_an_lbl_landing'      => 'Marketing page visit (came from landing page)',
        'alg_an_lbl_view'         => 'Visitor reached the aligner quiz page',
        'alg_an_lbl_complete'     => 'Submitted form (became a lead)',
        // New lead-capture ending — only used by [aligner_form_ghl ending="v2"]
        'alg_v2_case_map'         => "Generally straight | Mild | 3–6 months\nSlightly crowded | Mild | 6–9 months\nGaps between teeth | Mild | 6–9 months\nModerately crowded | Moderate | 9–14 months\nVery crowded | Complex | 12–18 months",
        'alg_v2_bite_case'        => 'Moderate | 9–14 months',
        'alg_v2_included'         => "\$1000 off Invisalign treatment\nFree consultation + 3D iTero scan\nFree retainers after treatment",
        'alg_v2_phone_note'       => "We'll text your estimate once. No spam. Reply STOP anytime.",
        'alg_v2_doctors'          => '',
        'alg_v2_doctor_photos'    => '',
        'alg_v2_address'          => '',
        'alg_v2_trust'            => 'iTero 3D scanner on-site',
        'alg_v2_sms_number'       => '',
        'alg_v2_cases'            => '',
        'alg_v2_gallery_url'      => '',

        // ── Implant Cost Estimator ────────────────────────────────────────
        'imp_landing_pages'    => [],
        'imp_an_lbl_landing'   => 'Marketing page visit (came from landing page)',
        'imp_an_lbl_view'      => 'Visitor reached the implant estimator page',
        'imp_an_lbl_complete'  => 'Submitted form (became a lead)',
        'imp_accent_color'     => '#1e3a5f',
        'imp_success_url'      => '',
        'imp_currency'         => '$',
        'imp_single_min'       => '3000',
        'imp_single_max'       => '6000',
        'imp_multi_min'        => '5000',
        'imp_multi_max'        => '20000',
        'imp_arch_min'         => '24000',
        'imp_arch_max'         => '30000',
        'imp_graft_min'        => '650',
        'imp_graft_max'        => '1100',
        // Extraction fee note (off by default — enable per clinic when extractions are billed separately)
        'imp_extract_enabled'   => '0',
        'imp_extract_single_min'=> '100',
        'imp_extract_single_max'=> '300',
        'imp_extract_arch_min'  => '100',
        'imp_extract_arch_max'  => '300',
        'imp_show_full_arch'   => '1',
        'imp_show_financing'   => '1',
        'imp_financing_text'   => 'Flexible financing available — ask us about monthly payment plans.',
        'imp_disclaimer'       => 'Prices shown are estimates only. Final cost depends on your specific needs, bone density, and treatment plan. A consultation is required for an accurate quote.',
        'imp_intro_title'      => 'Get Your Free Implant Cost Estimate',
        'imp_intro_heading'    => 'Dental Implant Cost Estimator',
        'imp_intro_subtitle'   => "Answer 4 quick questions and we'll give you a personalised cost range for your dental implant treatment.",
        'imp_intro_bullets'    => "Takes under 2 minutes\nNo obligation — 100% free\nInstant, personalised estimate",
        'imp_intro_btn'        => 'Get My Estimate',
        'imp_intro_btn_url'    => '',
        // Optional toggle-controlled blocks on the intro screen (off by default)
        'imp_intro_trust_show' => '0',
        'imp_intro_trust_text' => '',
        'imp_intro_micro_show' => '0',
        'imp_intro_micro_text' => '',
        'imp_router_title'     => 'What are you looking to replace?',
        'imp_router_sub'       => 'Select the option that best describes your situation.',
        'imp_router_opts'  => json_encode([
            ['val'=>'single',   'label'=>'One missing tooth',                    'sub'=>'Replace a single tooth with an implant'],
            ['val'=>'multiple', 'label'=>'Several missing teeth',                'sub'=>'Replace 2 to 5 individual teeth'],
            ['val'=>'fullarch', 'label'=>'A denture or most/all teeth in an arch','sub'=>'Full-arch or All-on-4 / All-on-6'],
        ], JSON_UNESCAPED_UNICODE),

        'imp_single_qs' => json_encode([
            ['id'=>'a1','title'=>'Where is the tooth located?','subtitle'=>'Location affects restoration complexity and the materials used.','type'=>'radio','field'=>'toothLocation','required'=>true,
             'opts'=>[['val'=>'front','label'=>'Front','sub'=>'Visible when smiling'],['val'=>'back','label'=>'Back','sub'=>'Chewing tooth (molar or premolar)'],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
            ['id'=>'a2','title'=>'How long has the tooth been missing?','subtitle'=>'This helps us assess potential bone changes at the site.','type'=>'radio','field'=>'timeMissing','required'=>true,
             'opts'=>[['val'=>'not-removed','label'=>"Tooth hasn't been removed yet",'sub'=>''],['val'=>'under-6mo','label'=>'Less than 6 months','sub'=>''],['val'=>'6-12mo','label'=>'6–12 months','sub'=>''],['val'=>'1-3yr','label'=>'1–3 years','sub'=>''],['val'=>'3yr+','label'=>'3+ years','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
            ['id'=>'a3','title'=>'Has a dentist mentioned bone loss or the need for bone grafting?','subtitle'=>'This can affect your treatment plan and overall timeline.','type'=>'radio','field'=>'boneGraft','pricing_role'=>'bone_graft','required'=>true,
             'opts'=>[['val'=>'yes','label'=>'Yes','sub'=>''],['val'=>'no','label'=>'No','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
            ['id'=>'a4','title'=>'What best describes your situation?','subtitle'=>'This helps us tailor your estimate to your current needs.','type'=>'radio','field'=>'situationSingle','required'=>true,
             'opts'=>[['val'=>'already-missing','label'=>'Tooth already missing','sub'=>''],['val'=>'needs-removal','label'=>'Tooth needs to be removed','sub'=>''],['val'=>'bridge-crown','label'=>'Replacing a bridge or crown','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
        ], JSON_UNESCAPED_UNICODE),

        'imp_multi_qs' => json_encode([
            ['id'=>'m1','title'=>'How many teeth are you looking to replace?','subtitle'=>"We'll use this to calculate your personalized range.",'type'=>'radio','field'=>'teethCount','required'=>true,
             'opts'=>[['val'=>'2','label'=>'2 teeth','sub'=>''],['val'=>'3','label'=>'3 teeth','sub'=>''],['val'=>'4','label'=>'4 teeth','sub'=>''],['val'=>'5','label'=>'5 teeth','sub'=>''],['val'=>'6','label'=>'6 teeth','sub'=>''],['val'=>'7','label'=>'7 teeth','sub'=>'']]],
            ['id'=>'m2','title'=>'Where are the teeth located?','subtitle'=>'Location affects restoration complexity and materials.','type'=>'radio','field'=>'teethLocation','required'=>true,
             'opts'=>[['val'=>'front','label'=>'Front','sub'=>'Visible when smiling'],['val'=>'back','label'=>'Back','sub'=>'Chewing teeth'],['val'=>'both','label'=>'Both front and back','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
            ['id'=>'m3','title'=>'How long have the teeth been missing?','subtitle'=>'This helps us assess potential bone changes at the sites.','type'=>'radio','field'=>'timeMissingMult','required'=>true,
             'opts'=>[['val'=>'not-removed','label'=>"Teeth haven't been removed yet",'sub'=>''],['val'=>'under-6mo','label'=>'Less than 6 months','sub'=>''],['val'=>'6-12mo','label'=>'6–12 months','sub'=>''],['val'=>'1-3yr','label'=>'1–3 years','sub'=>''],['val'=>'3yr+','label'=>'3+ years','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
            ['id'=>'m4','title'=>'Has a dentist mentioned bone loss or the need for bone grafting?','subtitle'=>'This can affect your treatment plan and overall timeline.','type'=>'radio','field'=>'boneGraftMult','pricing_role'=>'bone_graft','required'=>true,
             'opts'=>[['val'=>'yes','label'=>'Yes','sub'=>''],['val'=>'no','label'=>'No','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
            ['id'=>'m5','title'=>'What best describes your situation?','subtitle'=>'This helps us tailor your estimate to your current needs.','type'=>'radio','field'=>'situationMult','required'=>true,
             'opts'=>[['val'=>'already-missing','label'=>'Teeth already missing','sub'=>''],['val'=>'needs-removal','label'=>'Some teeth need to be removed','sub'=>''],['val'=>'bridge-crown','label'=>'Replacing bridges or crowns','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
        ], JSON_UNESCAPED_UNICODE),

        'imp_arch_qs' => json_encode([
            ['id'=>'b1','title'=>'Which arch are you looking to replace?','subtitle'=>'Upper, lower, or both — this shapes your treatment overview.','type'=>'radio','field'=>'archSelection','required'=>true,
             'opts'=>[['val'=>'upper','label'=>'Upper','sub'=>'Top teeth'],['val'=>'lower','label'=>'Lower','sub'=>'Bottom teeth'],['val'=>'both','label'=>'Both','sub'=>'Full mouth restoration']]],
            ['id'=>'b2','title'=>'What best describes your current situation?','subtitle'=>'This helps us understand your starting point.','type'=>'radio','field'=>'situationArch','required'=>true,
             'opts'=>[['val'=>'wearing-denture','label'=>'Wearing a denture','sub'=>''],['val'=>'failing-teeth','label'=>'Multiple failing teeth','sub'=>''],['val'=>'beyond-repair','label'=>'Teeth beyond repair','sub'=>''],['val'=>'not-sure','label'=>'Not sure','sub'=>'']]],
            ['id'=>'b3','title'=>'How long have you had missing or failing teeth?','subtitle'=>'Duration helps determine bone volume and treatment complexity.','type'=>'radio','field'=>'archDuration','required'=>true,
             'opts'=>[['val'=>'under-1yr','label'=>'Less than 1 year','sub'=>''],['val'=>'1-5yr','label'=>'1–5 years','sub'=>''],['val'=>'5yr+','label'=>'5+ years','sub'=>'']]],
        ], JSON_UNESCAPED_UNICODE),

        'imp_ins_q' => json_encode(
            ['id'=>'ins','title'=>'Do you have dental insurance?','subtitle'=>'Insurance can reduce your out-of-pocket cost.','type'=>'radio','field'=>'insurance','required'=>true,
             'opts'=>[['val'=>'yes','label'=>'Yes (I have coverage)','sub'=>''],['val'=>'no','label'=>'No','sub'=>'']]],
        JSON_UNESCAPED_UNICODE),
        'imp_result_single_suffix'   => 'for a single dental implant',
        'imp_result_multiple_suffix' => 'Based on number of teeth at the per-implant rate',
        'imp_result_fullarch_suffix' => 'per arch',
        'imp_result_title'     => 'Your Estimated Investment',
        'imp_result_subtitle'  => 'Based on the answers you provided today',
        'imp_result_sections'  => json_encode([
            ['title'=>'What this estimate reflects','items'=>['The type of tooth replacement you may need','Your treatment area','Possible complexity based on your answers','Whether additional support may be needed']],
            ['title'=>'What may affect your final cost','items'=>['Clinical exam findings','3D imaging','Bone grafting needs','Number of implants or restorations needed']],
            ["title"=>"What's included next",'items'=>['Complimentary consultation','Personalized treatment recommendations','A clearer next-step discussion with the team']],
        ], JSON_UNESCAPED_UNICODE),
        'imp_graft_display'    => 'addon',
        'imp_single_includes'  => json_encode([
            ['label'=>'Implant surgery',                      'enabled'=>true],
            ['label'=>'Abutment',                             'enabled'=>true],
            ['label'=>'Final crown / fixed prosthetic',       'enabled'=>true],
            ['label'=>'Surgical guide / treatment planning',  'enabled'=>false],
            ['label'=>'Temporary prosthesis',                 'enabled'=>false],
        ], JSON_UNESCAPED_UNICODE),
        'imp_fullarch_includes' => json_encode([
            ['label'=>'All-on-4/6 implant system',            'enabled'=>true],
            ['label'=>'Temporary fixed teeth',                'enabled'=>true],
            ['label'=>'Final prosthesis',                     'enabled'=>true],
            ['label'=>'Surgical guides',                      'enabled'=>true],
            ['label'=>'Temporary prosthesis (if applicable)', 'enabled'=>false],
        ], JSON_UNESCAPED_UNICODE),
        'imp_cta_book_enabled' => '1',
        'imp_cta_book_label'   => 'Book My Consultation',
        'imp_cta_book_url'     => '',
        'imp_cta_call_enabled' => '0',
        'imp_cta_call_label'   => 'Call the Office',
        'imp_cta_phone'        => '',
        'imp_consult_type'     => 'free',
        'imp_contact_title'    => 'Book Your Free Consultation',
        'imp_contact_subtitle' => "Enter your details and we'll reach out to confirm your free implant consultation.",
        'imp_contact_btn'      => 'Book My Free Consultation',
        'imp_contact_btn_url'  => '',
        'imp_contact_btn2_enabled' => '0',
        'imp_contact_btn2_label'   => 'Call Instead',
        'imp_contact_btn2_url'     => '',
        // Optional toggle-controlled blocks on the contact step (off by default)
        'imp_contact_progress_show' => '0',
        'imp_contact_progress_text' => 'Last step ✓',
        'imp_contact_consent_show'  => '0',
        'imp_contact_consent_text'  => '',
        'imp_contact_trust_show'    => '0',
        'imp_contact_trust_text'    => '',
        'imp_contact_trust_quote'   => '',
        'imp_hide_header'       => '0',
        'imp_show_price'        => '1',
        'imp_single_price'      => '0',
        'imp_single_price_value' => '5000',
        'imp_show_insurance'    => '1',
        'imp_no_price_title'    => 'Your Estimate Is Ready',
        'imp_no_price_subtitle' => 'Book a free consultation and our team will walk you through your personalised treatment options and costs.',
        'imp_no_price_btn'      => 'Book My Free Consultation',
        // Consultation offer gatekeeper step
        'imp_offer_enabled'    => '0',
        'imp_offer_badge'      => 'Limited Time Offer',
        'imp_offer_heading'    => 'Claim Your Free Consultation',
        'imp_offer_subtext'    => 'Before we connect you with our team, take advantage of this exclusive offer.',
        'imp_offer_bullets'    => "Complimentary implant consultation\nFree 3D imaging scan (CBCT)\nPersonalised treatment plan & cost breakdown",
        'imp_offer_claim_btn'  => 'Claim My Free Offer',
        'imp_offer_skip_btn'   => 'Skip for Now',
        'imp_offer_ghl_key'    => 'consultation_offer',
    ];
}

function cfg_get( $key = null ) {
    $opts = get_option( CFG_OPTION, [] );
    $opts = wp_parse_args( $opts, cfg_defaults() );
    // Ensure 'not-removed' option is always present regardless of DB state
    foreach ( [ 'imp_single_qs' => [ 'timeMissing', "Tooth hasn't been removed yet" ], 'imp_multi_qs' => [ 'timeMissingMult', "Teeth haven't been removed yet" ] ] as $qk => $meta ) {
        $qs = json_decode( $opts[ $qk ] ?? '', true );
        if ( ! is_array( $qs ) ) continue;
        $changed = false;
        foreach ( $qs as &$q ) {
            if ( ( $q['field'] ?? '' ) !== $meta[0] ) continue;
            if ( ! in_array( 'not-removed', array_column( $q['opts'] ?? [], 'val' ), true ) ) {
                array_unshift( $q['opts'], [ 'val' => 'not-removed', 'label' => $meta[1], 'sub' => '' ] );
                $changed = true;
            }
        }
        unset( $q );
        if ( $changed ) $opts[ $qk ] = wp_json_encode( $qs, JSON_UNESCAPED_UNICODE );
    }
    if ( $key !== null ) return $opts[ $key ] ?? null;
    return $opts;
}

// ═══════════════════════════════════════════════════════════════
//  GHL — AUTO-CREATE CUSTOM FIELDS + FOLDERS
// ═══════════════════════════════════════════════════════════════
function cfg_ghl_ensure_fields( $api_key, $location_id, $s ) {
    $logs = [];

    if ( ! $api_key || ! $location_id ) {
        return [ 'error' => 'missing api_key or location_id' ];
    }

    // Re-try every 6 hours — if the token gets upgraded we'll pick it up automatically
    $transient_key = 'cfg_ghl_fields_v8_' . md5( $location_id );
    if ( get_transient( $transient_key ) ) {
        return [ 'skipped' => 'transient active' ];
    }

    $base    = 'https://services.leadconnectorhq.com';
    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];

    // ── Fetch existing custom field keys ──
    $existing_keys = [];
    $r_list = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [
        'headers' => $headers,
        'timeout' => 10,
    ] );
    if ( is_wp_error( $r_list ) ) {
        $logs[] = 'customFields GET error: ' . $r_list->get_error_message();
        set_transient( $transient_key, '1', 6 * HOUR_IN_SECONDS );
        return $logs;
    }
    $list_code = wp_remote_retrieve_response_code( $r_list );
    if ( $list_code === 401 || $list_code === 403 ) {
        $logs[] = 'customFields GET ' . $list_code . ': token lacks custom-fields scope — create a Private Integration in GHL Settings with contacts.write + custom-fields.readonly + custom-fields.write';
        set_transient( $transient_key, '1', 6 * HOUR_IN_SECONDS );
        return $logs;
    }
    $b_list = json_decode( wp_remote_retrieve_body( $r_list ), true );
    foreach ( $b_list['customFields'] ?? [] as $f ) {
        if ( ! isset( $f['fieldKey'] ) ) continue;
        $fk   = $f['fieldKey'];                              // e.g. "contact.utmcampaign_custom"
        $bare = preg_replace( '/^contact\./', '', $fk );    // e.g. "utmcampaign_custom"
        $existing_keys[ $fk ]              = true;
        $existing_keys[ $bare ]            = true;
        $existing_keys[ strtolower($fk) ]  = true;
        $existing_keys[ strtolower($bare)] = true;
    }
    $logs[] = 'existing fields (' . count( $b_list['customFields'] ?? [] ) . '): ' . implode( ', ', array_column( $b_list['customFields'] ?? [], 'fieldKey' ) );

    // ── Fetch existing folders ──
    $existing_folders = [];
    $r_folders = wp_remote_get( "{$base}/locations/{$location_id}/customFieldsFolders", [
        'headers' => $headers,
        'timeout' => 10,
    ] );
    if ( ! is_wp_error( $r_folders ) ) {
        $fold_code = wp_remote_retrieve_response_code( $r_folders );
        $b_folders = json_decode( wp_remote_retrieve_body( $r_folders ), true );
        $logs[]    = 'folders GET status=' . $fold_code . ' body=' . wp_remote_retrieve_body( $r_folders );
        foreach ( $b_folders['folders'] ?? [] as $fd ) {
            if ( isset( $fd['name'] ) ) $existing_folders[ $fd['name'] ] = $fd['id'];
        }
    }

    // ── Create a folder (or return existing id) ──
    $make_folder = function( $name ) use ( $base, $headers, $location_id, &$existing_folders, &$logs ) {
        if ( isset( $existing_folders[ $name ] ) ) {
            $logs[] = 'folder "' . $name . '" already exists (id=' . $existing_folders[ $name ] . ')';
            return $existing_folders[ $name ];
        }
        $r = wp_remote_post( "{$base}/locations/{$location_id}/customFieldsFolders", [
            'headers' => $headers,
            'body'    => wp_json_encode( [ 'name' => $name ] ),
            'timeout' => 10,
        ] );
        if ( is_wp_error( $r ) ) {
            $logs[] = 'folder create "' . $name . '" WP_ERROR: ' . $r->get_error_message();
            return null;
        }
        $code   = wp_remote_retrieve_response_code( $r );
        $raw    = wp_remote_retrieve_body( $r );
        $b      = json_decode( $raw, true );
        $id     = $b['folder']['id'] ?? $b['id'] ?? null;
        $logs[] = 'folder create "' . $name . '" status=' . $code . ' id=' . $id . ' body=' . $raw;
        if ( $id ) $existing_folders[ $name ] = $id;
        return $id;
    };

    // ── Create a single custom field (skip if already exists) ──
    $make_field = function( $name, $key, $folder_id = null, $data_type = 'TEXT', $options = [] ) use ( $base, $headers, $location_id, $existing_keys, &$logs ) {
        if ( isset( $existing_keys[ $key ] ) || isset( $existing_keys[ strtolower($key) ] ) ) {
            $logs[] = '"' . $key . '" already exists — skipped';
            return;
        }
        $payload = [ 'name' => $name, 'fieldKey' => $key, 'dataType' => $data_type, 'position' => 0 ];
        if ( $options ) $payload['options'] = array_values( $options );
        if ( $folder_id ) $payload['parentId'] = $folder_id;
        $r      = wp_remote_post( "{$base}/locations/{$location_id}/customFields", [
            'headers' => $headers,
            'body'    => wp_json_encode( $payload ),
            'timeout' => 10,
        ] );
        $code   = is_wp_error( $r ) ? 'WP_ERROR' : wp_remote_retrieve_response_code( $r );
        $raw    = is_wp_error( $r ) ? $r->get_error_message() : wp_remote_retrieve_body( $r );
        $logs[] = '"' . $key . '" create status=' . $code . ' ' . $raw;
    };

    // ── Build implant field list dynamically from question editor ──
    $single_qs = json_decode( $s['imp_single_qs'], true ) ?: [];
    $multi_qs  = json_decode( $s['imp_multi_qs'],  true ) ?: [];
    $arch_qs   = json_decode( $s['imp_arch_qs'],   true ) ?: [];
    $ins_q     = json_decode( $s['imp_ins_q'],     true ) ?: null;
    $all_qs    = array_merge( $single_qs, $multi_qs, $arch_qs );
    if ( $ins_q ) $all_qs[] = $ins_q;

    $seen       = [];
    $imp_fields = [ 'implant_flow' => 'Flow Type', 'implant_range' => 'Estimated Range' ];
    foreach ( $all_qs as $q ) {
        $key = sanitize_key( $q['field'] ?? '' );
        if ( $key && ! isset( $seen[ $key ] ) ) {
            $seen[ $key ]                    = true;
            $imp_fields[ 'implant_' . $key ] = $q['title'] ?? $key;
        }
    }
    // Add consultation offer field if enabled
    $offer_key = sanitize_key( $s['imp_offer_ghl_key'] ?? 'consultation_offer' ) ?: 'consultation_offer';
    if ( $s['imp_offer_enabled'] === '1' ) {
        $imp_fields[ $offer_key ] = 'Consultation Offer';
    }

    // ── Create folders then fields ──
    $cf_folder     = $make_folder( 'Contact Form' );
    $router_folder = $make_folder( 'Router' );
    $imp_folder    = $make_folder( 'Implant Estimator' );
    $utm_folder    = $make_folder( 'UTMs' );

    $treatment_opts = array_values( array_filter( array_map( 'trim', explode( "\n", $s['treatment_options'] ?? '' ) ) ) );
    $make_field( 'Treatment Type',   'treatment_type',   $cf_folder, 'SINGLE_OPTIONS', $treatment_opts );
    $make_field( 'Patient Type',     'patient_type',     $cf_folder, 'SINGLE_OPTIONS', [ 'New patient', 'Existing patient' ] );
    $make_field( 'Automation Tester','automation_tester',$cf_folder );
    $make_field( 'Latest Form Date', 'latest_form_date', $router_folder );
    foreach ( $imp_fields as $key => $name ) $make_field( $name, $key, $imp_folder );
    // key = GHL fieldKey = display name (both the same per client requirement)
    foreach ( [ 'UTMCampaign_custom', 'UTMMedium_custom', 'UTMContent_custom',
                'UTMKeyword_custom', 'UTMTerm_custom', 'GCLID_custom' ] as $utm_key ) {
        $make_field( $utm_key, $utm_key, $utm_folder );
    }

    // ── Fetch actual stored fieldKeys from GHL so we can map them correctly in payloads ──
    $r_verify = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [
        'headers' => $headers,
        'timeout' => 10,
    ] );
    if ( ! is_wp_error( $r_verify ) ) {
        $b_verify = json_decode( wp_remote_retrieve_body( $r_verify ), true );
        // Match by bare fieldKey (strip contact. prefix, lowercase) — robust regardless of name casing
        $bare_to_post = [
            'utmcampaign_custom' => 'utm_campaign',
            'utmmedium_custom'   => 'utm_medium',
            'utmcontent_custom'  => 'utm_content',
            'utmkeyword_custom'  => 'utm_keyword',
            'utmterm_custom'     => 'utm_term',
            'gclid_custom'       => 'gclid',
        ];
        $key_map = [];
        foreach ( $b_verify['customFields'] ?? [] as $f ) {
            if ( ! isset( $f['fieldKey'] ) ) continue;
            $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ) );
            if ( isset( $bare_to_post[ $bare ] ) ) {
                $key_map[ $bare_to_post[ $bare ] ] = $f['fieldKey'];
            }
        }
        update_option( 'cfg_utm_key_map_' . md5( $location_id ), $key_map );
        $logs[] = 'UTM key map stored: ' . wp_json_encode( $key_map );
    }

    set_transient( $transient_key, '1', 6 * HOUR_IN_SECONDS );
    return $logs;
}

// ═══════════════════════════════════════════════════════════════
//  GHL FIELDS — ADMIN AJAX: CHECK + CREATE
// ═══════════════════════════════════════════════════════════════
add_action( 'wp_ajax_cfg_check_ghl_fields',        'cfg_ajax_check_ghl_fields' );
add_action( 'wp_ajax_cfg_create_ghl_field',        'cfg_ajax_create_ghl_field' );
add_action( 'wp_ajax_cfg_move_ghl_fields',         'cfg_ajax_move_ghl_fields' );
add_action( 'wp_ajax_cfg_save_folder_ids',         'cfg_ajax_save_folder_ids' );
add_action( 'wp_ajax_cfg_detect_folder_ids',       'cfg_ajax_detect_folder_ids' );
add_action( 'wp_ajax_cfg_create_checker_fields',   'cfg_ajax_create_checker_fields' );
add_action( 'wp_ajax_cfg_delete_checker_fields',   'cfg_ajax_delete_checker_fields' );
add_action( 'wp_ajax_cfg_fix_treatment_dropdown',  'cfg_ajax_fix_treatment_dropdown' );
add_action( 'wp_ajax_cfg_sync_treatment_options',  'cfg_ajax_sync_treatment_options' );
add_action( 'wp_ajax_cfg_analytics_refresh',       'cfg_ajax_analytics_refresh' );

// Checker field definitions: key → folder name
function cfg_checker_fields() {
    return [
        'cfg_checker_contact_form'    => 'Contact Form',
        'cfg_checker_invisalign_form' => 'Invisalign Form',
        'cfg_checker_implants_form'   => 'Implants Form',
        'cfg_checker_utm_forms'       => 'UTM Forms',
        'cfg_checker_router'          => 'Router',
    ];
}

function cfg_ajax_create_checker_fields() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';
    if ( ! $api_key || ! $location_id ) wp_send_json_error( 'API key or Location ID not configured.' );

    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];
    $base    = 'https://services.leadconnectorhq.com';
    $created = [];
    $errors  = [];

    foreach ( cfg_checker_fields() as $key => $folder ) {
        $label = ucwords( str_replace( [ 'cfg_checker_', '_' ], [ '', ' ' ], $key ) ) . ' Checker';
        $r     = wp_remote_post( "{$base}/locations/{$location_id}/customFields", [
            'headers' => $headers,
            'body'    => wp_json_encode( [ 'name' => $label, 'fieldKey' => $key, 'dataType' => 'TEXT', 'position' => 0 ] ),
            'timeout' => 15,
        ] );
        $code = is_wp_error( $r ) ? 0 : wp_remote_retrieve_response_code( $r );
        if ( $code >= 200 && $code < 300 ) {
            $created[] = $key;
        } else {
            $body = is_wp_error( $r ) ? $r->get_error_message() : ( json_decode( wp_remote_retrieve_body( $r ), true )['message'] ?? 'HTTP ' . $code );
            // 400 usually means field already exists — treat as ok
            if ( $code === 400 ) { $created[] = $key; } else { $errors[] = $key . ': ' . $body; }
        }
    }

    wp_send_json_success( [ 'created' => $created, 'errors' => $errors ] );
}

function cfg_ajax_delete_checker_fields() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';
    if ( ! $api_key || ! $location_id ) wp_send_json_error( 'API key or Location ID not configured.' );

    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];
    $base = 'https://services.leadconnectorhq.com';

    // Fetch all fields to find checker IDs
    $fr = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [
        'headers' => $headers, 'timeout' => 15,
    ] );
    if ( is_wp_error( $fr ) ) wp_send_json_error( $fr->get_error_message() );

    $checker_keys = array_keys( cfg_checker_fields() );
    $deleted = [];
    $errors  = [];

    foreach ( json_decode( wp_remote_retrieve_body( $fr ), true )['customFields'] ?? [] as $f ) {
        $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ?? '' ) );
        if ( ! in_array( $bare, $checker_keys, true ) ) continue;

        $dr   = wp_remote_request( "{$base}/locations/{$location_id}/customFields/{$f['id']}", [
            'method'  => 'DELETE',
            'headers' => $headers,
            'timeout' => 15,
        ] );
        $code = is_wp_error( $dr ) ? 0 : wp_remote_retrieve_response_code( $dr );
        if ( $code >= 200 && $code < 300 ) {
            $deleted[] = $bare;
        } else {
            $errors[] = $bare . ': HTTP ' . $code;
        }
    }

    wp_send_json_success( [ 'deleted' => $deleted, 'errors' => $errors ] );
}

function cfg_ghl_field_definitions( $s ) {
    // ── Implant fields (dynamic from question editor) ──
    $single_qs = json_decode( $s['imp_single_qs'], true ) ?: [];
    $multi_qs  = json_decode( $s['imp_multi_qs'],  true ) ?: [];
    $arch_qs   = json_decode( $s['imp_arch_qs'],   true ) ?: [];
    $ins_q     = json_decode( $s['imp_ins_q'],     true ) ?: null;
    $all_qs    = array_merge( $single_qs, $multi_qs, $arch_qs );
    if ( $ins_q ) $all_qs[] = $ins_q;

    $imp_fields   = [];
    $imp_fields[] = [ 'name' => 'Flow Type',      'key' => 'implant_flow' ];
    $imp_fields[] = [ 'name' => 'Estimated Range', 'key' => 'implant_range' ];
    $seen = [];
    foreach ( $all_qs as $q ) {
        $k = sanitize_key( $q['field'] ?? '' );
        if ( $k && ! isset( $seen[$k] ) ) {
            $seen[$k]     = true;
            $imp_fields[] = [ 'name' => $q['title'] ?? $k, 'key' => 'implant_' . $k ];
        }
    }
    $offer_key_def = sanitize_key( $s['imp_offer_ghl_key'] ?? 'consultation_offer' ) ?: 'consultation_offer';
    if ( $s['imp_offer_enabled'] === '1' ) {
        $imp_fields[] = [ 'name' => 'Consultation Offer', 'key' => $offer_key_def ];
    }

    // ── Invisalign fields (dynamic from aligner quiz steps) ──
    $alg_steps  = cfg_aligner_get();
    $alg_fields = [];
    foreach ( $alg_steps as $step ) {
        if ( empty( $step['field_key'] ) ) continue;
        $alg_fields[] = [
            'name' => $step['question'] ?? $step['field_key'],
            'key'  => sanitize_key( $step['field_key'] ),
        ];
    }

    // Each field has: name, key, folder (GHL folder name to put it in)
    $cf = array_map( fn($f) => $f + ['folder' => 'Contact Form'],    [
        [ 'name' => 'Treatment Type',    'key' => 'treatment_type' ],
        [ 'name' => 'Patient Type',      'key' => 'patient_type' ],
        [ 'name' => 'Automation Tester', 'key' => 'automation_tester' ],
    ] );
    $router = array_map( fn($f) => $f + ['folder' => 'Router'], [
        [ 'name' => 'Latest Form Date', 'key' => 'latest_form_date' ],
    ] );
    $alg = array_map( fn($f) => $f + ['folder' => 'Invisalign Form'],  $alg_fields );
    $imp = array_map( fn($f) => $f + ['folder' => 'Implants Form'],    $imp_fields );
    $utms = array_map( fn($f) => $f + ['folder' => 'UTM Forms'], [
        [ 'name' => 'UTMCampaign_custom', 'key' => 'UTMCampaign_custom' ],
        [ 'name' => 'UTMMedium_custom',   'key' => 'UTMMedium_custom' ],
        [ 'name' => 'UTMContent_custom',  'key' => 'UTMContent_custom' ],
        [ 'name' => 'UTMKeyword_custom',  'key' => 'UTMKeyword_custom' ],
        [ 'name' => 'UTMTerm_custom',     'key' => 'UTMTerm_custom' ],
        [ 'name' => 'GCLID_custom',       'key' => 'GCLID_custom' ],
    ] );

    return [
        'Contact Form'    => $cf,
        'Router'          => $router,
        'Invisalign Form' => $alg,
        'Implants Form'   => $imp,
        'UTM Forms'       => $utms,
    ];
}

// ═══════════════════════════════════════════════════════════════
//  ANALYTICS — AJAX REFRESH
// ═══════════════════════════════════════════════════════════════

function cfg_analytics_resolve_range( $preset, $custom_from = '', $custom_to = '' ) {
    $now = current_time( 'timestamp' );
    switch ( $preset ) {
        case 'today':
            return [ 'from' => date('Y-m-d',$now), 'to' => date('Y-m-d',$now), 'label' => 'Today', 'preset' => 'today' ];
        case 'yesterday':
            return [ 'from' => date('Y-m-d',strtotime('-1 day',$now)), 'to' => date('Y-m-d',strtotime('-1 day',$now)), 'label' => 'Yesterday', 'preset' => 'yesterday' ];
        case '1w':
            return [ 'from' => date('Y-m-d',strtotime('-6 days',$now)), 'to' => date('Y-m-d',$now), 'label' => 'Last 7 days', 'preset' => '1w' ];
        case '2w':
            return [ 'from' => date('Y-m-d',strtotime('-13 days',$now)), 'to' => date('Y-m-d',$now), 'label' => 'Last 2 weeks', 'preset' => '2w' ];
        case '3m':
            return [ 'from' => date('Y-m-d',strtotime('-89 days',$now)), 'to' => date('Y-m-d',$now), 'label' => 'Last 3 months', 'preset' => '3m' ];
        case '1y':
            return [ 'from' => date('Y-m-d',strtotime('-364 days',$now)), 'to' => date('Y-m-d',$now), 'label' => 'Last 1 year', 'preset' => '1y' ];
        case 'custom':
            $from = preg_match('/^\d{4}-\d{2}-\d{2}$/',$custom_from) ? $custom_from : date('Y-m-d',strtotime('-29 days',$now));
            $to   = preg_match('/^\d{4}-\d{2}-\d{2}$/',$custom_to)   ? $custom_to   : date('Y-m-d',$now);
            if ($from > $to) { $t=$from; $from=$to; $to=$t; }
            return [ 'from' => $from, 'to' => $to, 'label' => date('M j, Y',strtotime($from)).' – '.date('M j, Y',strtotime($to)), 'preset' => 'custom' ];
        default:
            return [ 'from' => date('Y-m-d',strtotime('-29 days',$now)), 'to' => date('Y-m-d',$now), 'label' => 'Last 30 days', 'preset' => '1m' ];
    }
}

function cfg_render_analytics_inner( $range ) {
    global $wpdb;
    $s          = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $an_from    = $range['from'];
    $an_to      = $range['to'];
    $an_label   = $range['label'];
    $an_preset  = $range['preset'];
    $an_table   = $wpdb->prefix . 'cfg_entries';
    $an_where   = "DATE(created_at) >= '{$an_from}' AND DATE(created_at) <= '{$an_to}'";
    $an_days    = max( 1, (int) round( ( strtotime($an_to) - strtotime($an_from) ) / 86400 ) + 1 );

    $daily = $wpdb->get_results(
        "SELECT DATE(created_at) AS day, form_type, COUNT(*) AS cnt FROM {$an_table}
         WHERE {$an_where} GROUP BY DATE(created_at), form_type ORDER BY day ASC", ARRAY_A
    );
    $daily_by_form_map = [];
    foreach ( $daily as $row ) $daily_by_form_map[$row['day']][$row['form_type']] = (int)$row['cnt'];
    $daily_filled = [];
    for ( $i = 0; $i < $an_days; $i++ ) {
        $d     = date('Y-m-d', strtotime("+{$i} days", strtotime($an_from)));
        $forms = $daily_by_form_map[$d] ?? [];
        $daily_filled[] = [
            'day'      => date('M j', strtotime($d)),
            'day_full' => date('D, M j Y', strtotime($d)),
            'cnt'      => array_sum( $forms ),
            'forms'    => $forms,
        ];
    }
    $max_daily = max( 1, max( array_column($daily_filled,'cnt') ) );

    $all_meta = $wpdb->get_col("SELECT meta FROM {$an_table} WHERE {$an_where}");
    $src = [ 'Google Ads' => 0, 'UTM Campaign' => 0, 'Direct / Organic' => 0 ];
    foreach ( $all_meta as $m ) {
        $d = json_decode($m, true) ?: [];
        if (!empty($d['gclid']))          $src['Google Ads']++;
        elseif (!empty($d['utm_campaign'])) $src['UTM Campaign']++;
        else                               $src['Direct / Organic']++;
    }
    $src_total = max(1, array_sum($src));

    $by_form = $wpdb->get_results(
        "SELECT form_type, COUNT(*) AS cnt FROM {$an_table} WHERE {$an_where} GROUP BY form_type", ARRAY_A
    );
    $form_map = [];
    foreach ( $by_form as $r ) $form_map[$r['form_type']] = (int)$r['cnt'];
    $form_labels_all = ['contact'=>'Contact Form','aligner'=>'Aligner Quiz','implant'=>'Implant Estimator','review'=>'Review Form'];

    $total_30    = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$an_table} WHERE {$an_where}");
    $errors_30   = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$an_table} WHERE ghl_status='error' AND {$an_where}");
    $success_30  = $total_30 - $errors_30;
    $success_pct = $total_30 > 0 ? round($success_30 / $total_30 * 100) : 100;
    $today_cnt   = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$an_table} WHERE DATE(created_at) = CURDATE()");
    $week_cnt    = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$an_table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $all_time    = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$an_table}");

    $ev_table        = $wpdb->prefix . 'cfg_events';
    $ev_table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$ev_table}'") === $ev_table;
    $an_ev_where     = "DATE(created_at) >= '{$an_from}' AND DATE(created_at) <= '{$an_to}'";

    $cr_forms_list = ['contact','aligner','implant'];
    $cr_today = []; $cr_30d = [];
    $daily_ev_map = []; $imp_steps_raw = []; $imp_exits_raw = []; $alg_steps_raw = []; $alg_exits_raw = [];

    if ( $ev_table_exists ) {
        foreach ( $cr_forms_list as $ft ) {
            foreach ( ['today' => "DATE(created_at) = CURDATE()", 'range' => $an_ev_where] as $period => $where ) {
                $rows = $wpdb->get_results(
                    $wpdb->prepare("SELECT event_type, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table} WHERE form_type=%s AND {$where} GROUP BY event_type", $ft), ARRAY_A
                );
                $map = [];
                foreach ( $rows as $r ) $map[$r['event_type']] = (int)$r['cnt'];
                if ($period === 'today') $cr_today[$ft] = $map; else $cr_30d[$ft] = $map;
            }
        }
        foreach ( ['today' => "DATE(created_at) = CURDATE()", 'range' => $an_ev_where] as $period => $where ) {
            $rows = $wpdb->get_results("SELECT event_type, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table} WHERE {$where} GROUP BY event_type", ARRAY_A);
            $map = [];
            foreach ( $rows as $r ) $map[$r['event_type']] = (int)$r['cnt'];
            if ($period === 'today') $cr_today['_all'] = $map; else $cr_30d['_all'] = $map;
        }
        $daily_evs = $wpdb->get_results(
            "SELECT DATE(created_at) AS day, event_type, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table}
             WHERE {$an_ev_where} AND event_type IN ('view','start','complete')
             GROUP BY day, event_type ORDER BY day ASC", ARRAY_A
        );
        foreach ( $daily_evs as $r ) $daily_ev_map[$r['day']][$r['event_type']] = (int)$r['cnt'];

        $imp_steps_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table}
             WHERE form_type='implant' AND event_type='step' AND {$an_ev_where} GROUP BY step_key ORDER BY cnt DESC", ARRAY_A
        );
        $imp_exits_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(*) AS drop_offs FROM (
                SELECT SUBSTRING_INDEX(GROUP_CONCAT(step_key ORDER BY created_at DESC SEPARATOR '|'),'|',1) AS step_key
                FROM {$ev_table} WHERE form_type='implant' AND event_type='step' AND {$an_ev_where}
                AND session_id NOT IN (SELECT DISTINCT session_id FROM {$ev_table} WHERE form_type='implant' AND event_type='complete' AND {$an_ev_where})
                GROUP BY session_id) last_steps GROUP BY step_key ORDER BY drop_offs DESC", ARRAY_A
        );
        // Include 'start' events in aligner step reach so intro click (step_0) shows up
        $alg_steps_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table}
             WHERE form_type='aligner' AND event_type IN ('step','start') AND {$an_ev_where} AND step_key != '' GROUP BY step_key ORDER BY cnt DESC", ARRAY_A
        );
        $alg_exits_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(*) AS drop_offs FROM (
                SELECT SUBSTRING_INDEX(GROUP_CONCAT(step_key ORDER BY created_at DESC SEPARATOR '|'),'|',1) AS step_key
                FROM {$ev_table} WHERE form_type='aligner' AND event_type='step' AND {$an_ev_where}
                AND session_id NOT IN (SELECT DISTINCT session_id FROM {$ev_table} WHERE form_type='aligner' AND event_type='complete' AND {$an_ev_where})
                GROUP BY session_id) last_steps GROUP BY step_key ORDER BY drop_offs DESC", ARRAY_A
        );
        // Landing-page view counts (prepended after sorting)
        $alg_view_cnt = (int)$wpdb->get_var("SELECT COUNT(DISTINCT session_id) FROM {$ev_table} WHERE form_type='aligner' AND event_type='view' AND {$an_ev_where}");
        $imp_view_cnt = (int)$wpdb->get_var("SELECT COUNT(DISTINCT session_id) FROM {$ev_table} WHERE form_type='implant' AND event_type='view' AND {$an_ev_where}");
        // Marketing-page landing counts
        $alg_landing_cnt = (int)$wpdb->get_var("SELECT COUNT(DISTINCT session_id) FROM {$ev_table} WHERE form_type='aligner' AND event_type='landing' AND {$an_ev_where}");
        $imp_landing_cnt = (int)$wpdb->get_var("SELECT COUNT(DISTINCT session_id) FROM {$ev_table} WHERE form_type='implant' AND event_type='landing' AND {$an_ev_where}");

        // ── Session-based journey split: sessions WITH landing event vs WITHOUT ──
        $imp_landing_subq = "(SELECT DISTINCT session_id FROM {$ev_table} WHERE form_type='implant' AND event_type='landing' AND {$an_ev_where})";
        $alg_landing_subq = "(SELECT DISTINCT session_id FROM {$ev_table} WHERE form_type='aligner' AND event_type='landing' AND {$an_ev_where})";

        // Implant — DIRECT journey (sessions that did NOT hit a landing page)
        $imp_steps_direct_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table}
             WHERE form_type='implant' AND event_type='step' AND {$an_ev_where}
             AND session_id NOT IN {$imp_landing_subq}
             GROUP BY step_key ORDER BY cnt DESC", ARRAY_A
        );
        $imp_view_direct = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='implant' AND event_type='view' AND {$an_ev_where}
             AND session_id NOT IN {$imp_landing_subq}"
        );
        $imp_comp_direct = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='implant' AND event_type='complete' AND {$an_ev_where}
             AND session_id NOT IN {$imp_landing_subq}"
        );

        // Implant — VIA-LANDING journey (sessions that DID hit a landing page)
        $imp_steps_via_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table}
             WHERE form_type='implant' AND event_type='step' AND {$an_ev_where}
             AND session_id IN {$imp_landing_subq}
             GROUP BY step_key ORDER BY cnt DESC", ARRAY_A
        );
        $imp_view_via = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='implant' AND event_type='view' AND {$an_ev_where}
             AND session_id IN {$imp_landing_subq}"
        );
        $imp_comp_via = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='implant' AND event_type='complete' AND {$an_ev_where}
             AND session_id IN {$imp_landing_subq}"
        );

        // Aligner — DIRECT journey
        $alg_steps_direct_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table}
             WHERE form_type='aligner' AND event_type IN ('step','start') AND {$an_ev_where} AND step_key != ''
             AND session_id NOT IN {$alg_landing_subq}
             GROUP BY step_key ORDER BY cnt DESC", ARRAY_A
        );
        $alg_view_direct = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='aligner' AND event_type='view' AND {$an_ev_where}
             AND session_id NOT IN {$alg_landing_subq}"
        );
        $alg_comp_direct = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='aligner' AND event_type='complete' AND {$an_ev_where}
             AND session_id NOT IN {$alg_landing_subq}"
        );

        // Aligner — VIA-LANDING journey
        $alg_steps_via_raw = $wpdb->get_results(
            "SELECT step_key, COUNT(DISTINCT session_id) AS cnt FROM {$ev_table}
             WHERE form_type='aligner' AND event_type IN ('step','start') AND {$an_ev_where} AND step_key != ''
             AND session_id IN {$alg_landing_subq}
             GROUP BY step_key ORDER BY cnt DESC", ARRAY_A
        );
        $alg_view_via = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='aligner' AND event_type='view' AND {$an_ev_where}
             AND session_id IN {$alg_landing_subq}"
        );
        $alg_comp_via = (int)$wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$ev_table}
             WHERE form_type='aligner' AND event_type='complete' AND {$an_ev_where}
             AND session_id IN {$alg_landing_subq}"
        );
    }

    // ── Override 'complete' with actual submission counts (cfg_submissions = source of truth) ──
    $actual_today_rows = $wpdb->get_results(
        "SELECT form_type, COUNT(*) AS cnt FROM {$an_table} WHERE DATE(created_at) = CURDATE() AND form_type IN ('contact','aligner','implant') GROUP BY form_type", ARRAY_A
    );
    $actual_range_rows = $wpdb->get_results(
        "SELECT form_type, COUNT(*) AS cnt FROM {$an_table} WHERE {$an_where} AND form_type IN ('contact','aligner','implant') GROUP BY form_type", ARRAY_A
    );
    $actual_today_all = 0; $actual_range_all = 0;
    foreach ( $actual_today_rows as $r ) {
        $cr_today[$r['form_type']]['complete'] = (int)$r['cnt'];
        $actual_today_all += (int)$r['cnt'];
    }
    foreach ( $actual_range_rows as $r ) {
        $cr_30d[$r['form_type']]['complete'] = (int)$r['cnt'];
        $actual_range_all += (int)$r['cnt'];
    }
    foreach ( $cr_forms_list as $ft ) {
        if ( ! isset($cr_today[$ft]['complete']) ) $cr_today[$ft]['complete'] = 0;
        if ( ! isset($cr_30d[$ft]['complete'])   ) $cr_30d[$ft]['complete']   = 0;
    }
    $cr_today['_all']['complete'] = $actual_today_all;
    $cr_30d['_all']['complete']   = $actual_range_all;

    // ── Call clicks (tel: links) — counted per click, attributed to the landing page's form or 'site' ──
    // Taps = every click (raw); sessions = unique session_ids, comparable with the other columns.
    $calls_today = []; $calls_range = []; $call_sessions_range = [];
    if ( $ev_table_exists ) {
        foreach ( ['today' => "DATE(created_at) = CURDATE()", 'range' => $an_ev_where] as $period => $where ) {
            $rows = $wpdb->get_results( "SELECT form_type, COUNT(*) AS cnt, COUNT(DISTINCT session_id) AS sess FROM {$ev_table} WHERE event_type='call' AND {$where} GROUP BY form_type", ARRAY_A );
            $map  = []; $smap = [];
            foreach ( (array) $rows as $r ) { $map[ $r['form_type'] ] = (int) $r['cnt']; $smap[ $r['form_type'] ] = (int) $r['sess']; }
            $map['_all'] = array_sum( $map );
            if ( $period === 'today' ) { $calls_today = $map; continue; }
            $calls_range = $map;
            // Session IDs are per form type, so the overall unique count needs its own query.
            $smap['_all'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT form_type, session_id) FROM {$ev_table} WHERE event_type='call' AND {$where}" );
            $call_sessions_range = $smap;
        }
    }

    // ── Sort steps into natural form order (not by count) ──
    // Note: 'intro' is intentionally excluded — it's the page's initial state, captured by the 'view' event.
    $imp_natural_order = ['router','a1','a2','a3','a4','m1','m2','m3','m4','m5','b1','b2','b3','ins','offer','lead','result-single','result-multiple','result-fullarch','summary'];
    $alg_cfg = cfg_aligner_get();
    $alg_cfg_order = array_values(array_map(function($step,$i){ $fk=$step['field_key']??''; return $fk?:('step_'.$i); }, $alg_cfg, array_keys($alg_cfg)));

    if ( ! empty( $imp_steps_raw ) ) {
        usort( $imp_steps_raw, function($a,$b) use($imp_natural_order) {
            $ai = array_search($a['step_key'],$imp_natural_order); $bi = array_search($b['step_key'],$imp_natural_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }
    if ( ! empty( $imp_exits_raw ) ) {
        usort( $imp_exits_raw, function($a,$b) use($imp_natural_order) {
            $ai = array_search($a['step_key'],$imp_natural_order); $bi = array_search($b['step_key'],$imp_natural_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }
    if ( ! empty( $alg_steps_raw ) ) {
        usort( $alg_steps_raw, function($a,$b) use($alg_cfg_order) {
            $ai = array_search($a['step_key'],$alg_cfg_order); $bi = array_search($b['step_key'],$alg_cfg_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }
    if ( ! empty( $alg_exits_raw ) ) {
        usort( $alg_exits_raw, function($a,$b) use($alg_cfg_order) {
            $ai = array_search($a['step_key'],$alg_cfg_order); $bi = array_search($b['step_key'],$alg_cfg_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }

    // ── Sort the session-split arrays into natural order ──
    if ( ! empty( $imp_steps_direct_raw ) ) {
        usort( $imp_steps_direct_raw, function($a,$b) use($imp_natural_order) {
            $ai = array_search($a['step_key'],$imp_natural_order); $bi = array_search($b['step_key'],$imp_natural_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }
    if ( ! empty( $imp_steps_via_raw ) ) {
        usort( $imp_steps_via_raw, function($a,$b) use($imp_natural_order) {
            $ai = array_search($a['step_key'],$imp_natural_order); $bi = array_search($b['step_key'],$imp_natural_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }
    if ( ! empty( $alg_steps_direct_raw ) && ! empty( $alg_cfg_order ) ) {
        usort( $alg_steps_direct_raw, function($a,$b) use($alg_cfg_order) {
            $ai = array_search($a['step_key'],$alg_cfg_order); $bi = array_search($b['step_key'],$alg_cfg_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }
    if ( ! empty( $alg_steps_via_raw ) && ! empty( $alg_cfg_order ) ) {
        usort( $alg_steps_via_raw, function($a,$b) use($alg_cfg_order) {
            $ai = array_search($a['step_key'],$alg_cfg_order); $bi = array_search($b['step_key'],$alg_cfg_order);
            return (($ai===false)?999:$ai) - (($bi===false)?999:$bi);
        });
    }

    // Prepend _view row to DIRECT journey, _landing + _view to VIA-LANDING journey
    if ( ! empty( $imp_view_direct ) ) array_unshift( $imp_steps_direct_raw, ['step_key' => '_view', 'cnt' => $imp_view_direct] );
    if ( ! empty( $alg_view_direct ) ) array_unshift( $alg_steps_direct_raw, ['step_key' => '_view', 'cnt' => $alg_view_direct] );
    if ( ! empty( $imp_view_via ) )    array_unshift( $imp_steps_via_raw,    ['step_key' => '_view', 'cnt' => $imp_view_via] );
    if ( ! empty( $alg_view_via ) )    array_unshift( $alg_steps_via_raw,    ['step_key' => '_view', 'cnt' => $alg_view_via] );
    if ( ! empty( $imp_landing_cnt ) ) array_unshift( $imp_steps_via_raw,    ['step_key' => '_landing', 'cnt' => $imp_landing_cnt] );
    if ( ! empty( $alg_landing_cnt ) ) array_unshift( $alg_steps_via_raw,    ['step_key' => '_landing', 'cnt' => $alg_landing_cnt] );

    // Append complete row to each
    if ( ! empty( $imp_comp_direct ) ) $imp_steps_direct_raw[] = ['step_key' => '_complete', 'cnt' => $imp_comp_direct];
    if ( ! empty( $alg_comp_direct ) ) $alg_steps_direct_raw[] = ['step_key' => '_complete', 'cnt' => $alg_comp_direct];
    if ( ! empty( $imp_comp_via ) )    $imp_steps_via_raw[]    = ['step_key' => '_complete', 'cnt' => $imp_comp_via];
    if ( ! empty( $alg_comp_via ) )    $alg_steps_via_raw[]    = ['step_key' => '_complete', 'cnt' => $alg_comp_via];

    $imp_has_landing       = ! empty( $imp_landing_cnt );
    $alg_has_landing       = ! empty( $alg_landing_cnt );
    $imp_landing_configured = ! empty( array_filter( (array)( $s['imp_landing_pages'] ?? [] ) ) );
    $alg_landing_configured = ! empty( array_filter( (array)( $s['alg_landing_pages'] ?? [] ) ) );

    // ── Fill in canonical steps with 0 counts so all questions are always visible ──
    $cfg_fill_funnel = function( $rows, $canonical, $top_keys = [], $bottom_keys = [] ) {
        $by_key = [];
        foreach ( $rows as $r ) $by_key[ $r['step_key'] ] = (int) $r['cnt'];
        $out = [];
        foreach ( $top_keys as $k ) {
            if ( isset( $by_key[ $k ] ) ) $out[] = [ 'step_key' => $k, 'cnt' => $by_key[ $k ] ];
        }
        foreach ( $canonical as $k ) {
            $out[] = [ 'step_key' => $k, 'cnt' => $by_key[ $k ] ?? 0 ];
        }
        foreach ( $bottom_keys as $k ) {
            if ( isset( $by_key[ $k ] ) ) $out[] = [ 'step_key' => $k, 'cnt' => $by_key[ $k ] ];
        }
        return $out;
    };
    $cfg_fill_dropoff = function( $rows, $canonical ) {
        $by_key = [];
        foreach ( $rows as $r ) $by_key[ $r['step_key'] ] = (int) $r['drop_offs'];
        $out = [];
        foreach ( $canonical as $k ) {
            $out[] = [ 'step_key' => $k, 'drop_offs' => $by_key[ $k ] ?? 0 ];
        }
        return $out;
    };
    if ( $ev_table_exists ) {
        $imp_steps_direct_raw = $cfg_fill_funnel( $imp_steps_direct_raw ?? [], $imp_natural_order, ['_view'], ['_complete'] );
        $imp_steps_via_raw    = $cfg_fill_funnel( $imp_steps_via_raw    ?? [], $imp_natural_order, ['_landing','_view'], ['_complete'] );
        $alg_steps_direct_raw = $cfg_fill_funnel( $alg_steps_direct_raw ?? [], $alg_cfg_order,     ['_view'], ['_complete'] );
        $alg_steps_via_raw    = $cfg_fill_funnel( $alg_steps_via_raw    ?? [], $alg_cfg_order,     ['_landing','_view'], ['_complete'] );
        $imp_exits_raw        = $cfg_fill_dropoff( $imp_exits_raw       ?? [], $imp_natural_order );
        $alg_exits_raw        = $cfg_fill_dropoff( $alg_exits_raw       ?? [], $alg_cfg_order );
    }

    // ── HTML output ──
    ob_start();
    ?>
    <style>
    .cfg-an-tabnav{display:inline-flex;gap:2px;background:#f1f5f9;border-radius:10px;padding:4px;margin-bottom:22px;flex-wrap:wrap;}
    .cfg-an-tabnav button{background:transparent;border:none;padding:9px 18px;font-size:13px;font-weight:600;color:#64748b;cursor:pointer;border-radius:7px;transition:background .15s,color .15s,box-shadow .15s;display:inline-flex;align-items:center;gap:6px;}
    .cfg-an-tabnav button:hover{color:#1d2327;background:rgba(255,255,255,.55);}
    .cfg-an-tabnav button.active{background:#fff;color:#2271b1;box-shadow:0 1px 3px rgba(0,0,0,.08);}
    .cfg-an-tab-content{display:none;}
    .cfg-an-tab-content.active{display:block;}
    </style>
    <div class="cfg-an-tabnav">
        <button type="button" data-an-tab="all" class="active">All Forms</button>
        <button type="button" data-an-tab="implant">Implant Estimator<?php if ($imp_has_landing ?? false): ?> <span style="font-size:10px;color:#6366f1;">●</span><?php endif; ?></button>
        <button type="button" data-an-tab="aligner">Aligner Quiz<?php if ($alg_has_landing ?? false): ?> <span style="font-size:10px;color:#6366f1;">●</span><?php endif; ?></button>
        <button type="button" data-an-tab="contact">Contact Form</button>
    </div>

    <div class="cfg-an-tab-content active" data-an-tab="all">
    <div class="cfg-an-grid">
        <!-- Submissions chart -->
        <div class="cfg-an-card cfg-an-full">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:18px;gap:20px;">
                <div>
                    <div style="font-size:15px;font-weight:700;color:#1d2327;margin-bottom:3px;line-height:1.2;">Daily Submissions</div>
                    <div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">Form submissions per day · <?= esc_html($an_label) ?></div>
                </div>
                <?php $peak = max(0, $max_daily ?? 0); ?>
                <div style="display:flex;gap:18px;align-items:flex-start;flex-shrink:0;">
                    <div style="text-align:right;">
                        <div style="font-size:24px;font-weight:700;color:#2271b1;line-height:1;"><?= (int)($total_30 ?? 0) ?></div>
                        <div style="font-size:10px;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-top:5px;font-weight:600;">Total</div>
                    </div>
                    <div style="text-align:right;">
                        <div style="font-size:24px;font-weight:700;color:#1d2327;line-height:1;"><?= (int)$peak ?></div>
                        <div style="font-size:10px;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-top:5px;font-weight:600;">Peak day</div>
                    </div>
                </div>
            </div>
            <div class="cfg-bar-chart">
            <?php
            $form_colors = ['contact' => '#2271b1', 'aligner' => '#7c3aed', 'implant' => '#0891b2'];
            $form_names  = ['contact' => 'Contact Form', 'aligner' => 'Aligner Quiz', 'implant' => 'Implant Estimator'];
            foreach ( $daily_filled as $d ):
                $bar_pct = $d['cnt'] > 0 ? round( $d['cnt'] / $max_daily * 100 ) : 0;
            ?>
                <div class="cfg-bar-col">
                    <div class="cfg-bar-tip">
                        <div style="font-weight:700;margin-bottom:4px;"><?= esc_html($d['day_full']) ?></div>
                        <div style="color:#9ca3af;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Total: <strong style="color:#fff;font-size:13px;letter-spacing:0;text-transform:none;"><?= (int)$d['cnt'] ?></strong></div>
                        <?php foreach ( ['contact', 'aligner', 'implant'] as $ft ): $c = $d['forms'][$ft] ?? 0; ?>
                        <div class="cfg-bar-tip-row" style="color:<?= $c>0?'#fff':'#6b7280' ?>;">
                            <span><span class="cfg-bar-tip-dot" style="background:<?= $form_colors[$ft] ?>;<?= $c===0?'opacity:.4;':'' ?>"></span><?= esc_html($form_names[$ft]) ?></span>
                            <strong><?= $c ?></strong>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ( $d['cnt'] === 0 ): ?>
                        <div class="cfg-bar" style="height:4px;background:#e5e7eb;"></div>
                    <?php else: ?>
                        <div class="cfg-bar-stack" style="height:<?= $bar_pct ?>%;">
                            <?php foreach ( ['contact', 'aligner', 'implant'] as $ft ):
                                $c = $d['forms'][$ft] ?? 0;
                                if ( $c <= 0 ) continue;
                            ?>
                            <div style="flex:<?= $c ?>;background:<?= $form_colors[$ft] ?>;"></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
            <!-- Legend -->
            <div style="display:flex;gap:14px;margin-top:10px;font-size:11px;color:#6b7280;align-items:center;">
                <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:8px;height:8px;border-radius:50%;background:#2271b1;"></span>Contact Form</span>
                <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:8px;height:8px;border-radius:50%;background:#7c3aed;"></span>Aligner Quiz</span>
                <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:8px;height:8px;border-radius:50%;background:#0891b2;"></span>Implant Estimator</span>
                <span style="color:#9ca3af;margin-left:auto;">Hover any day for breakdown</span>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:10px;color:#9ca3af;margin-top:4px;">
                <?php $an_mid = (int)floor((count($daily_filled)-1)/2); ?>
                <span><?= esc_html($daily_filled[0]['day']) ?></span>
                <?php if (count($daily_filled)>2): ?><span><?= esc_html($daily_filled[$an_mid]['day']) ?></span><?php endif; ?>
                <span><?= esc_html($daily_filled[count($daily_filled)-1]['day']) ?></span>
            </div>
        </div>

        <!-- Traffic source -->
        <div class="cfg-an-card">
            <h3>Traffic Source</h3>
            <?php foreach ( $src as $label => $count ):
                $colors = ['Google Ads'=>'#4285f4','UTM Campaign'=>'#f59e0b','Direct / Organic'=>'#10b981'];
                $pct = round($count/$src_total*100);
            ?>
            <div class="cfg-src-row">
                <span style="width:8px;height:8px;border-radius:50%;background:<?= $colors[$label] ?>;flex-shrink:0;display:inline-block;"></span>
                <span class="cfg-src-label"><?= esc_html($label) ?></span>
                <div class="cfg-src-bar-bg"><div class="cfg-src-bar-fill" style="width:<?= $pct ?>%;background:<?= $colors[$label] ?>;"></div></div>
                <span style="font-size:12px;color:#374151;width:60px;text-align:right;flex-shrink:0;white-space:nowrap;"><strong><?= $count ?></strong> <span style="color:#9ca3af;font-weight:400;"><?= $pct ?>%</span></span>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- By form: split bar (leads vs fills) -->
        <div class="cfg-an-card">
            <h3>Form Leads &amp; Conversions <span style="font-size:11px;font-weight:400;color:#9ca3af;text-transform:none;letter-spacing:0;"><?= esc_html($an_label) ?></span></h3>
            <?php
            $fc_map = ['contact'=>'#2271b1','aligner'=>'#7c3aed','implant'=>'#0891b2'];
            $fl_map = ['contact'=>'Contact Form','aligner'=>'Aligner Quiz','implant'=>'Implant Estimator'];
            // Max entered across all forms (for bar scaling)
            $all_entered_max = max(1, max(array_map(function($fk) use($cr_30d){ return $cr_30d[$fk]['start']??0; }, ['contact','aligner','implant'])));
            foreach ( ['contact','aligner','implant'] as $fkey ):
                $entered  = $cr_30d[$fkey]['start']    ?? 0;
                $filled   = $cr_30d[$fkey]['complete'] ?? 0;
                $visited  = $cr_30d[$fkey]['view']     ?? 0;
                $rate     = $entered > 0 ? round($filled/$entered*100) : null;
                $rcol     = $rate!==null ? ($rate>=50?'#16a34a':($rate>=25?'#f59e0b':'#dc2626')) : '#9ca3af';
                $bar_total = round($entered / $all_entered_max * 100); // overall bar width relative to max form
                $fill_pct  = $entered > 0 ? round($filled/$entered*100) : 0; // filled portion within the bar
            ?>
            <div style="margin-bottom:16px;">
                <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:5px;">
                    <span style="font-size:12px;font-weight:600;color:<?= $fc_map[$fkey] ?>;"><?= esc_html($fl_map[$fkey]) ?></span>
                    <span style="font-size:12px;color:#374151;">
                        <strong style="color:<?= $rcol ?>;"><?= $filled ?></strong> fills /
                        <strong><?= $entered ?></strong> entered
                        <?php if ($rate!==null): ?>&nbsp;<strong style="font-size:13px;color:<?= $rcol ?>;"><?= $rate ?>%</strong><?php endif; ?>
                    </span>
                </div>
                <!-- Split bar: filled (form color) over entered (light), scaled to max -->
                <div style="height:14px;border-radius:7px;background:#f3f4f6;overflow:hidden;">
                    <div style="width:<?= $bar_total ?>%;height:100%;border-radius:7px;background:#e2e8f0;position:relative;">
                        <div style="position:absolute;left:0;top:0;height:100%;width:<?= $fill_pct ?>%;background:<?= $fc_map[$fkey] ?>;border-radius:7px;"></div>
                    </div>
                </div>
                <div style="font-size:10px;color:#9ca3af;margin-top:3px;"><?= $visited ?> unique visitors</div>
            </div>
            <?php endforeach; ?>
            <p style="font-size:10px;color:#d1d5db;margin:4px 0 0;">Unique visitors = every unique person who opened the page (1 per person) · Entries = started interacting · Bar = fills ÷ entries</p>
        </div>

        <!-- GHL send rate -->
        <div class="cfg-an-card">
            <h3>GHL Send Rate</h3>
            <?php $ghl_color=$success_pct>=90?'#16a34a':($success_pct>=70?'#f59e0b':'#dc2626'); ?>
            <div style="display:flex;align-items:center;gap:24px;margin-bottom:18px;">
                <div style="position:relative;width:80px;height:80px;flex-shrink:0;">
                    <svg viewBox="0 0 36 36" style="width:80px;height:80px;transform:rotate(-90deg)">
                        <circle cx="18" cy="18" r="15.9" fill="none" stroke="#f3f4f6" stroke-width="3.5"/>
                        <circle cx="18" cy="18" r="15.9" fill="none" stroke="<?= $ghl_color ?>" stroke-width="3.5"
                            stroke-dasharray="<?= $success_pct ?> 100" stroke-linecap="round"/>
                    </svg>
                    <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:700;color:<?= $ghl_color ?>;"><?= $success_pct ?>%</div>
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span style="width:20px;height:20px;border-radius:50%;background:#dcfce7;display:flex;align-items:center;justify-content:center;font-size:11px;color:#16a34a;flex-shrink:0;">✓</span>
                        <span style="font-size:13px;color:#374151;"><strong><?= $success_30 ?></strong> sent successfully</span>
                    </div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span style="width:20px;height:20px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;font-size:11px;color:#dc2626;flex-shrink:0;">✗</span>
                        <span style="font-size:13px;color:#374151;"><strong><?= $errors_30 ?></strong> failed</span>
                    </div>
                </div>
            </div>
            <?php if ($errors_30>0): ?>
            <a href="<?= esc_url(admin_url('admin.php?page='.CFG_SLUG.'&cfg_tab=entries&filter_status=error')) ?>" style="font-size:12px;color:#b91c1c;display:inline-flex;align-items:center;gap:4px;">View failed entries →</a>
            <?php else: ?>
            <p style="font-size:12px;color:#16a34a;margin:0;background:#f0fdf4;border-radius:6px;padding:8px 12px;">All submissions reached GHL successfully.</p>
            <?php endif; ?>
        </div>

        <!-- Quick stats -->
        <div class="cfg-an-card">
            <h3>Quick Stats</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                <div class="cfg-an-stat-tile">
                    <div class="cfg-an-stat-num"><?= $today_cnt ?></div>
                    <div class="cfg-an-stat-lbl">Today</div>
                </div>
                <div class="cfg-an-stat-tile">
                    <div class="cfg-an-stat-num"><?= $week_cnt ?></div>
                    <div class="cfg-an-stat-lbl">This Week</div>
                </div>
                <div class="cfg-an-stat-tile" style="background:#eff6ff;">
                    <div class="cfg-an-stat-num" style="color:#2271b1;"><?= $total_30 ?></div>
                    <div class="cfg-an-stat-lbl" style="color:#93c5fd;"><?= esc_html($an_label) ?></div>
                </div>
                <div class="cfg-an-stat-tile">
                    <div class="cfg-an-stat-num"><?= $all_time ?></div>
                    <div class="cfg-an-stat-lbl">All Time</div>
                </div>
            </div>
        </div>
    </div><!-- /cfg-an-grid -->

    <?php if (!$ev_table_exists): ?>
    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:14px 18px;font-size:13px;color:#92400e;margin-bottom:20px;">
        ⏳ Conversion tracking activates after your next site visit. Data will appear here once the first form view is recorded.
    </div>
    </div><!-- /All Forms tab (no events branch) -->
    <?php else:
    // Helper
    if (!function_exists('cfg_ev_cell')):
    function cfg_ev_cell($map) {
        $started=$map['start']??0; $comp=$map['complete']??0;
        if (!$started && !$comp) return '<span style="color:#9ca3af;font-size:12px;">—</span>';
        if (!$started) return '<div style="text-align:right;"><strong style="font-size:14px;color:#9ca3af;">—</strong><div style="font-size:11px;color:#9ca3af;margin-top:1px;">'.$comp.' filled</div></div>';
        $pct=round($comp/$started*100);
        $col=$pct>=50?'#16a34a':($pct>=25?'#f59e0b':'#dc2626');
        return '<div style="text-align:right;"><strong style="font-size:14px;color:'.$col.';">'.$pct.'%</strong><div style="font-size:11px;color:#9ca3af;margin-top:1px;">'.$comp.' / '.$started.' entered</div></div>';
    }
    endif;
    if (!function_exists('cfg_call_cell')):
    function cfg_call_cell($range_cnt, $today_cnt, $range_sessions = 0) {
        if (!$range_cnt && !$today_cnt) return '<div style="text-align:right;"><span style="color:#9ca3af;font-size:12px;">—</span></div>';
        return '<div style="text-align:right;"><strong style="font-size:14px;color:#1d2327;">'.(int)$range_cnt.'</strong><div style="font-size:11px;color:#9ca3af;margin-top:1px;">'.(int)$range_sessions.' unique · '.(int)$today_cnt.' today</div></div>';
    }
    endif;
    $cr_form_labels = ['_all'=>'All Forms','contact'=>'Contact Form','aligner'=>'Aligner Quiz','implant'=>'Implant Estimator'];
    $cr_form_colors = ['_all'=>'#374151','contact'=>'#2271b1','aligner'=>'#7c3aed','implant'=>'#0891b2'];
    // Calls on pages that aren't an implant/aligner landing page get their own row so the "All" total adds up.
    if ( ! empty( $calls_range['site'] ) || ! empty( $calls_today['site'] ) ) {
        $cr_form_labels['site'] = 'Other Pages (calls only)';
        $cr_form_colors['site'] = '#6b7280';
    }
    ?>

    <!-- Conversion Rate Table -->
    <div class="cfg-an-card" style="margin-bottom:20px;">
        <h3>Conversion Rate <span style="font-size:10px;font-weight:500;color:#c4b5fd;text-transform:none;letter-spacing:0;margin-left:4px;">fills ÷ entries · unique sessions</span></h3>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead>
                <tr>
                    <th style="text-align:left;padding:0 0 10px;color:#9ca3af;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;width:40%;border-bottom:1px solid #f3f4f6;">Form</th>
                    <th style="text-align:right;padding:0 16px 10px 0;color:#9ca3af;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #f3f4f6;">Today</th>
                    <th style="text-align:right;padding:0 16px 10px 0;color:#9ca3af;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #f3f4f6;"><?= esc_html($an_label) ?></th>
                    <th style="text-align:right;padding:0 0 10px;color:#9ca3af;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #f3f4f6;" title="Every tap on a phone link is counted; unique = distinct sessions">Call taps</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($cr_form_labels as $key => $label):
                $is_all = $key === '_all';
            ?>
            <tr style="border-bottom:1px solid #f3f4f6;<?= $is_all?'background:#fafafa;':'' ?>">
                <td style="padding:11px 0 11px 10px;border-left:3px solid <?= $cr_form_colors[$key] ?>;<?= $is_all?'font-weight:700;':'' ?>color:<?= $cr_form_colors[$key] ?>;"><?= esc_html($label) ?></td>
                <td style="padding:11px 16px 11px 0;"><?= cfg_ev_cell($cr_today[$key]??[]) ?></td>
                <td style="padding:11px 16px 11px 0;"><?= cfg_ev_cell($cr_30d[$key]??[]) ?></td>
                <td style="padding:11px 0;"><?= cfg_call_cell($calls_range[$key]??0, $calls_today[$key]??0, $call_sessions_range[$key]??0) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p style="font-size:10px;color:#d1d5db;margin:12px 0 0;">Entered = sessions that started interacting · Unique visitors shown in Form Leads card · Call taps = every tap on a phone (tel:) link in the selected range (unique = distinct sessions), attributed to the landing page it happened on</p>
    </div>

    <!-- Conversion Rate Line Chart -->
    <?php
    $chart_days=[];
    for ($i=0;$i<$an_days;$i++) {
        $d=date('Y-m-d',strtotime("+{$i} days",strtotime($an_from)));
        $s=$daily_ev_map[$d]['start']??0; $c=$daily_ev_map[$d]['complete']??0;
        $chart_days[]=[ 'day'=>date('M j',strtotime($d)), 'rate'=>$s>0?round($c/$s*100):null, 'views'=>$s, 'comp'=>$c ];
    }
    $has_chart_data = count(array_filter(array_column($chart_days,'rate'),fn($r)=>$r!==null))>0;
    $chart_total    = count($chart_days);
    $chart_max_i    = max(1,$chart_total-1);
    ?>
    <div class="cfg-an-card" style="margin-bottom:20px;">
        <h3>Conversion Rate — <?= esc_html($an_label) ?> <span style="font-size:11px;font-weight:400;color:#9ca3af;text-transform:none;letter-spacing:0;">fills ÷ entries, all forms</span></h3>
        <?php if (!$has_chart_data): ?>
        <p style="font-size:13px;color:#9ca3af;margin:0;">No conversion data yet — visit your forms to start tracking.</p>
        <?php else: ?>
        <div style="position:relative;height:140px;margin-bottom:8px;">
            <svg viewBox="0 0 600 120" style="width:100%;height:100%;overflow:visible;" preserveAspectRatio="none">
                <?php foreach ([0,25,50,75,100] as $pct): $y=110-$pct*1.1; ?>
                <line x1="0" y1="<?= $y ?>" x2="600" y2="<?= $y ?>" stroke="#f3f4f6" stroke-width="1"/>
                <?php endforeach; ?>
                <?php
                $segments=[]; $cur_seg=[];
                foreach ($chart_days as $i => $d) {
                    $x=round($i/$chart_max_i*600,1);
                    if ($d['rate']!==null) { $y=round(110-$d['rate']*1.1,1); $cur_seg[]=$x.','.$y; }
                    else { if ($cur_seg) {$segments[]=$cur_seg;$cur_seg=[];} }
                }
                if ($cur_seg) $segments[]=$cur_seg;
                foreach ($segments as $seg): if (count($seg)<2) continue;
                ?>
                <polyline points="<?= implode(' ',$seg) ?>" fill="none" stroke="#2271b1" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
                <?php endforeach; ?>
                <?php foreach ($chart_days as $i => $d):
                    if ($d['rate']===null) continue;
                    $x=round($i/$chart_max_i*600,1); $y=round(110-$d['rate']*1.1,1);
                ?>
                <circle cx="<?= $x ?>" cy="<?= $y ?>" r="3.5" fill="#2271b1" stroke="#fff" stroke-width="1.5">
                    <title><?= esc_attr($d['day']) ?>: <?= $d['rate'] ?>% (<?= $d['comp'] ?> filled / <?= $d['views'] ?> entered)</title>
                </circle>
                <?php endforeach; ?>
            </svg>
            <div style="position:absolute;top:0;left:-32px;height:100%;display:flex;flex-direction:column;justify-content:space-between;font-size:10px;color:#9ca3af;pointer-events:none;">
                <span>100%</span><span>75%</span><span>50%</span><span>25%</span><span>0%</span>
            </div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:10px;color:#9ca3af;padding-left:0;">
            <?php $chart_mid=(int)floor(($chart_total-1)/2); ?>
            <span><?= esc_html($chart_days[0]['day']) ?></span>
            <?php if ($chart_total>2): ?><span><?= esc_html($chart_days[$chart_mid]['day']) ?></span><?php endif; ?>
            <span><?= esc_html($chart_days[$chart_total-1]['day']) ?></span>
        </div>
        <?php endif; ?>
    </div>

    </div><!-- /All Forms tab -->

    <?php
    $imp_step_labels = [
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

    // Reusable renderer for the drop-off card
    $cfg_render_dropoff = function($title, $subtitle, $rows, $labels) {
        $total = array_sum(array_column($rows, 'drop_offs'));
        $max   = max(1, !empty($rows) ? max(array_map('intval', array_column($rows, 'drop_offs'))) : 1);
        echo '<div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid #f87171;">';
        echo '<div style="margin-bottom:18px;"><div style="font-size:15px;font-weight:700;color:#dc2626;margin-bottom:3px;line-height:1.2;">'.esc_html($title).'</div><div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">'.esc_html($subtitle).'</div></div>';
        if ($total === 0) {
            echo '<p style="font-size:13px;color:#9ca3af;margin:0 0 14px;">No drop-offs yet — when a visitor leaves the form without completing, the last step they reached will be tracked here.</p>';
        } else {
            echo '<p style="font-size:12.5px;color:#6b7280;margin:0 0 16px;"><strong style="color:#1d2327;font-size:14px;">'.$total.'</strong> session'.($total!==1?'s':'').' left without completing.</p>';
        }
        foreach ($rows as $row) {
            $n     = (int) $row['drop_offs'];
            $lbl   = $labels[$row['step_key']] ?? $row['step_key'];
            $share = $total > 0 ? round($n / $total * 100) : 0;
            $barW  = round($n / $max * 100);
            $is0   = $n === 0;
            $color = $is0 ? '#cbd5e1' : ($share >= 30 ? '#dc2626' : ($share >= 15 ? '#f59e0b' : '#6b7280'));
            $lblc  = $is0 ? '#cbd5e1' : '#374151';
            $op    = $is0 ? '0.18' : '1';
            echo '<div class="cfg-src-row" style="align-items:center;">';
            echo '<span style="width:280px;flex-shrink:0;font-size:12px;color:'.$lblc.';line-height:1.4;">'.esc_html($lbl).'</span>';
            echo '<div class="cfg-src-bar-bg" style="flex:1;"><div class="cfg-src-bar-fill" style="width:'.max($barW,2).'%;background:'.$color.';opacity:'.$op.';"></div></div>';
            echo '<span style="font-size:13px;font-weight:'.($is0?'500':'700').';color:'.$color.';width:38px;text-align:right;flex-shrink:0;">'.$share.'%</span>';
            echo '<span style="font-size:11px;color:#9ca3af;width:48px;text-align:right;flex-shrink:0;">'.$n.' left</span>';
            echo '</div>';
        }
        echo '</div>';
    };

    // Reusable renderer for a step-reach funnel card
    $cfg_render_funnel = function($title, $subtitle, $rows, $color, $labels) {
        $max = max(1, !empty($rows) ? max(array_map('intval', array_column($rows, 'cnt'))) : 1);
        echo '<div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid '.$color.';">';
        echo '<div style="margin-bottom:18px;"><div style="font-size:15px;font-weight:700;color:'.$color.';margin-bottom:3px;line-height:1.2;">'.esc_html($title).'</div><div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">'.esc_html($subtitle).'</div></div>';
        if (empty($rows)) {
            echo '<p style="font-size:13px;color:#9ca3af;margin:0;">No data yet for this journey in the selected range.</p>';
        } else {
            foreach ($rows as $row) {
                $lbl  = $labels[$row['step_key']] ?? $row['step_key'];
                $cnt  = (int) $row['cnt'];
                $pct  = round( $cnt / $max * 100 );
                $is0  = $cnt === 0;
                $lblc = $is0 ? '#cbd5e1' : '#374151';
                $cntc = $is0 ? '#cbd5e1' : '#1d2327';
                $op   = $is0 ? '0.18' : '1';
                echo '<div class="cfg-src-row" style="align-items:center;">';
                echo '<span style="width:280px;flex-shrink:0;font-size:12px;color:'.$lblc.';line-height:1.4;">'.esc_html($lbl).'</span>';
                echo '<div class="cfg-src-bar-bg" style="flex:1;"><div class="cfg-src-bar-fill" style="width:'.max($pct,2).'%;background:'.$color.';opacity:'.$op.';"></div></div>';
                echo '<span style="font-size:13px;font-weight:'.($is0?'500':'600').';color:'.$cntc.';width:32px;text-align:right;flex-shrink:0;">'.$cnt.'</span>';
                echo '</div>';
            }
        }
        echo '</div>';
    };
    ?>

    <!-- ═══════════════════ IMPLANT ESTIMATOR TAB ═══════════════════ -->
    <div class="cfg-an-tab-content" data-an-tab="implant">
        <?php if ( $imp_landing_configured ): ?>
        <?php if ( $imp_has_landing ): ?>
        <?php $cfg_render_funnel(
            'Funnel — Visitors from Landing Page',
            'How visitors arriving from a configured marketing page move through the implant estimator. ' . $an_label . '.',
            $imp_steps_via_raw,
            '#6366f1',
            $imp_step_labels
        ); ?>
        <?php else: ?>
        <div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid #6366f1;background:#f8fafc;">
            <div style="font-size:15px;font-weight:700;color:#6366f1;margin-bottom:3px;">Funnel — Visitors from Landing Page</div>
            <div style="font-size:11.5px;color:#9ca3af;margin-bottom:14px;">Landing pages are configured, but no landing-page visits have been tracked yet in this range.</div>
            <div style="font-size:12.5px;color:#475569;background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:12px 14px;line-height:1.6;">
                <strong>Troubleshooting:</strong><br>
                1. Visit the configured landing page <em>in the same browser tab</em>, then click through to the estimator. Tabs don't share session storage.<br>
                2. View page source on the landing page and look for <code>&lt;!-- CFG Landing Tracker --&gt;</code> — it shows what the tracker sees.<br>
                3. Make sure the landing page is NOT the same page as the estimator (they should be separate pages).<br>
                4. Try in an incognito window if you've been testing — your old session may still be marked as "direct".
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
        <?php $cfg_render_funnel(
            'Funnel — Direct Visitors',
            ($imp_has_landing ? 'Visitors who reached the estimator without going through a configured landing page. ' : 'Every visitor who reached the implant estimator. ') . $an_label . '.',
            $imp_steps_direct_raw,
            '#0891b2',
            $imp_step_labels
        ); ?>

        <?php $cfg_render_dropoff(
            'Drop-off Points',
            'The last step each visitor reached before abandoning the implant estimator. ' . $an_label . '.',
            $imp_exits_raw,
            $imp_step_labels
        ); ?>
    </div><!-- /Implant tab -->

    <?php
    $alg_step_labels=[
        '_landing' => $s['alg_an_lbl_landing']  ?? 'Marketing page visit (came from landing page)',
        '_view'    => $s['alg_an_lbl_view']     ?? 'Visitor reached the aligner quiz page',
        '_complete'=> $s['alg_an_lbl_complete'] ?? 'Submitted form (became a lead)',
    ];
    foreach ($alg_cfg as $i => $step) {
        $fk=$step['field_key']??'';
        $lbl=mb_strimwidth($step['question']??$step['title']??('Step '.($i+1)),0,50,'…');
        $key=$fk ?: ('step_'.$i);
        if ($key==='step_0') $lbl='Intro screen (clicked "Start Questions")';
        $alg_step_labels[$key]=$lbl;
    }
    ?>

    <!-- ═══════════════════ ALIGNER QUIZ TAB ═══════════════════ -->
    <div class="cfg-an-tab-content" data-an-tab="aligner">
        <?php if ( $alg_landing_configured ): ?>
        <?php if ( $alg_has_landing ): ?>
        <?php $cfg_render_funnel(
            'Funnel — Visitors from Landing Page',
            'How visitors arriving from a configured marketing page move through the aligner quiz. ' . $an_label . '.',
            $alg_steps_via_raw,
            '#6366f1',
            $alg_step_labels
        ); ?>
        <?php else: ?>
        <div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid #6366f1;background:#f8fafc;">
            <div style="font-size:15px;font-weight:700;color:#6366f1;margin-bottom:3px;">Funnel — Visitors from Landing Page</div>
            <div style="font-size:11.5px;color:#9ca3af;margin-bottom:14px;">Landing pages are configured, but no landing-page visits have been tracked yet in this range.</div>
            <div style="font-size:12.5px;color:#475569;background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:12px 14px;line-height:1.6;">
                <strong>Troubleshooting:</strong><br>
                1. Visit the configured landing page (e.g. the Invisalign page) <em>in the same browser tab</em>, then click through to the aligner quiz. Tabs don't share session storage.<br>
                2. View page source on the landing page and look for <code>&lt;!-- CFG Landing Tracker --&gt;</code> — it shows what the tracker sees.<br>
                3. Make sure the landing page is NOT the same page as the aligner quiz (they should be separate pages).<br>
                4. Try in an incognito window if you've been testing — your old session may still be marked as "direct".
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
        <?php $cfg_render_funnel(
            'Funnel — Direct Visitors',
            ($alg_has_landing ? 'Visitors who reached the quiz without going through a configured landing page. ' : 'Every visitor who reached the aligner quiz. ') . $an_label . '.',
            $alg_steps_direct_raw,
            '#7c3aed',
            $alg_step_labels
        ); ?>

    <!-- Aligner drop-off -->
        <?php $cfg_render_dropoff(
            'Drop-off Points',
            'The last step each visitor reached before abandoning the aligner quiz. ' . $an_label . '.',
            $alg_exits_raw,
            $alg_step_labels
        ); ?>
    </div><!-- /Aligner tab -->

    <!-- ═══════════════════ CONTACT FORM TAB ═══════════════════ -->
    <div class="cfg-an-tab-content" data-an-tab="contact">
        <div class="cfg-an-card" style="margin-bottom:20px;border-top:3px solid #2271b1;">
            <div style="margin-bottom:18px;"><div style="font-size:15px;font-weight:700;color:#2271b1;margin-bottom:3px;line-height:1.2;">Contact Form Conversion</div><div style="font-size:11.5px;color:#9ca3af;line-height:1.4;">Visitors who reached the form, started filling, and submitted. <?= esc_html($an_label) ?>.</div></div>
            <?php
            $cf_view  = $cr_30d['contact']['view']     ?? 0;
            $cf_start = $cr_30d['contact']['start']    ?? 0;
            $cf_comp  = $cr_30d['contact']['complete'] ?? 0;
            $cf_rate  = $cf_start > 0 ? round($cf_comp / $cf_start * 100) : null;
            ?>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:14px;">
                <div style="background:#f8fafc;border-radius:10px;padding:16px;text-align:center;">
                    <div style="font-size:24px;font-weight:700;color:#1d2327;line-height:1;"><?= $cf_view ?></div>
                    <div style="font-size:10px;font-weight:600;color:#9ca3af;margin-top:6px;text-transform:uppercase;letter-spacing:.07em;">Page Loaded</div>
                </div>
                <div style="background:#f8fafc;border-radius:10px;padding:16px;text-align:center;">
                    <div style="font-size:24px;font-weight:700;color:#1d2327;line-height:1;"><?= $cf_start ?></div>
                    <div style="font-size:10px;font-weight:600;color:#9ca3af;margin-top:6px;text-transform:uppercase;letter-spacing:.07em;">Started Filling</div>
                </div>
                <div style="background:#eff6ff;border-radius:10px;padding:16px;text-align:center;">
                    <div style="font-size:24px;font-weight:700;color:#2271b1;line-height:1;"><?= $cf_comp ?></div>
                    <div style="font-size:10px;font-weight:600;color:#93c5fd;margin-top:6px;text-transform:uppercase;letter-spacing:.07em;">Submitted</div>
                </div>
            </div>
            <?php if ( $cf_rate !== null ): ?>
            <div style="font-size:13px;color:#374151;">Conversion rate: <strong style="color:<?= $cf_rate>=50?'#16a34a':($cf_rate>=25?'#f59e0b':'#dc2626') ?>;"><?= $cf_rate ?>%</strong> · <?= $cf_comp ?> of <?= $cf_start ?> people who started filling submitted</div>
            <?php else: ?>
            <div style="font-size:13px;color:#9ca3af;">No conversion data yet for this range.</div>
            <?php endif; ?>
        </div>
    </div><!-- /Contact tab -->

    <?php endif; // ev_table_exists ?>
    <?php
    return ob_get_clean();
}

function cfg_ajax_analytics_refresh() {
    check_ajax_referer( 'cfg_analytics_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
    $range = cfg_analytics_resolve_range(
        sanitize_key( $_POST['preset'] ?? '1m' ),
        sanitize_text_field( $_POST['from'] ?? '' ),
        sanitize_text_field( $_POST['to']   ?? '' )
    );
    wp_send_json_success( [ 'html' => cfg_render_analytics_inner( $range ), 'label' => $range['label'], 'preset' => $range['preset'] ] );
}

function cfg_ajax_check_ghl_fields() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';

    if ( ! $api_key || ! $location_id ) wp_send_json_error( 'API key or Location ID not configured.' );

    $r = wp_remote_get( 'https://services.leadconnectorhq.com/locations/' . $location_id . '/customFields', [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type'  => 'application/json',
            'Version'       => '2021-07-28',
        ],
        'timeout' => 15,
    ] );

    if ( is_wp_error( $r ) ) wp_send_json_error( $r->get_error_message() );
    $code = wp_remote_retrieve_response_code( $r );
    if ( $code === 401 || $code === 403 ) wp_send_json_error( 'Token lacks custom-fields scope (HTTP ' . $code . ').' );

    $body   = json_decode( wp_remote_retrieve_body( $r ), true );
    $existing = [];
    foreach ( $body['customFields'] ?? [] as $f ) {
        if ( isset( $f['fieldKey'] ) ) {
            $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ) );
            $existing[ $bare ]             = $f['fieldKey'];
            $existing[ $f['fieldKey'] ]    = $f['fieldKey'];
            $existing[ strtolower($f['fieldKey']) ] = $f['fieldKey'];
        }
    }

    $defs    = cfg_ghl_field_definitions( $s );
    $result  = [];
    foreach ( $defs as $group => $fields ) {
        foreach ( $fields as $f ) {
            $bare   = strtolower( $f['key'] );
            $exists = isset( $existing[ $bare ] ) || isset( $existing[ $f['key'] ] );
            $result[] = [
                'group'  => $group,
                'name'   => $f['name'],
                'key'    => $f['key'],
                'exists' => $exists,
            ];
        }
    }

    wp_send_json_success( $result );
}

function cfg_ajax_create_ghl_field() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';
    $field_key   = sanitize_text_field( $_POST['field_key'] ?? '' );
    $field_name  = sanitize_text_field( $_POST['field_name'] ?? $field_key );
    $folder_name = sanitize_text_field( $_POST['folder'] ?? '' );

    if ( ! $api_key || ! $location_id || ! $field_key ) wp_send_json_error( 'Missing parameters.' );

    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];
    $base = 'https://services.leadconnectorhq.com';

    // ── Resolve folder parentId if a folder name was provided ──
    $parent_id = null;
    if ( $folder_name ) {
        $fr = wp_remote_get( "{$base}/locations/{$location_id}/customFieldsFolders", [
            'headers' => $headers,
            'timeout' => 15,
        ] );
        if ( ! is_wp_error( $fr ) && wp_remote_retrieve_response_code( $fr ) < 300 ) {
            $fb = json_decode( wp_remote_retrieve_body( $fr ), true );
            foreach ( $fb['folders'] ?? [] as $folder ) {
                if ( strtolower( $folder['name'] ) === strtolower( $folder_name ) ) {
                    $parent_id = $folder['id'];
                    break;
                }
            }
        }
        // Create folder if it doesn't exist yet
        if ( ! $parent_id ) {
            $cr = wp_remote_post( "{$base}/locations/{$location_id}/customFieldsFolders", [
                'headers' => $headers,
                'body'    => wp_json_encode( [ 'name' => $folder_name ] ),
                'timeout' => 15,
            ] );
            if ( ! is_wp_error( $cr ) ) {
                $cb = json_decode( wp_remote_retrieve_body( $cr ), true );
                $parent_id = $cb['folder']['id'] ?? $cb['id'] ?? null;
            }
        }
    }

    // ── Create the custom field ──
    $payload = [
        'name'     => $field_name,
        'fieldKey' => $field_key,
        'dataType' => 'TEXT',
        'position' => 0,
    ];
    if ( $parent_id ) $payload['parentId'] = $parent_id;

    $r    = wp_remote_post( "{$base}/locations/{$location_id}/customFields", [
        'headers' => $headers,
        'body'    => wp_json_encode( $payload ),
        'timeout' => 15,
    ] );

    if ( is_wp_error( $r ) ) wp_send_json_error( $r->get_error_message() );
    $code = wp_remote_retrieve_response_code( $r );
    $body = json_decode( wp_remote_retrieve_body( $r ), true );

    if ( $code >= 200 && $code < 300 ) {
        // Bust the UTM key map cache so it refreshes
        delete_option( 'cfg_utm_key_map_' . md5( $location_id ) );
        wp_send_json_success( 'Field created.' );
    } else {
        wp_send_json_error( $body['message'] ?? 'HTTP ' . $code );
    }
}

// ── Fix Treatment Type field: convert to SINGLE_OPTIONS dropdown in GHL ──
function cfg_ajax_fix_treatment_dropdown() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';
    if ( ! $api_key || ! $location_id ) wp_send_json_error( 'API key or Location ID not configured.' );

    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];
    $base = 'https://services.leadconnectorhq.com';

    // Fetch all custom fields to find treatment_type
    $r = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [ 'headers' => $headers, 'timeout' => 15 ] );
    if ( is_wp_error( $r ) ) wp_send_json_error( $r->get_error_message() );

    $field_id    = null;
    $current_type = 'unknown';
    foreach ( json_decode( wp_remote_retrieve_body( $r ), true )['customFields'] ?? [] as $f ) {
        $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ?? '' ) );
        if ( $bare === 'treatment_type' ) {
            $field_id     = $f['id'];
            $current_type = $f['dataType'] ?? 'TEXT';
            break;
        }
    }

    // Build options list from WordPress settings
    $treatment_opts = array_values( array_filter( array_map( 'trim', explode( "\n", $s['treatment_options'] ?? '' ) ) ) );
    $create_payload = [ 'name' => 'Treatment Type', 'fieldKey' => 'treatment_type', 'dataType' => 'SINGLE_OPTIONS', 'options' => $treatment_opts, 'position' => 0 ];

    if ( $field_id ) {
        if ( $current_type === 'SINGLE_OPTIONS' ) {
            // Already a dropdown — just sync the options via PUT
            $r2   = wp_remote_request( "{$base}/locations/{$location_id}/customFields/{$field_id}", [
                'method'  => 'PUT',
                'headers' => $headers,
                'body'    => wp_json_encode( [ 'name' => 'Treatment Type', 'dataType' => 'SINGLE_OPTIONS', 'options' => $treatment_opts ] ),
                'timeout' => 15,
            ] );
            $code = is_wp_error( $r2 ) ? 0 : wp_remote_retrieve_response_code( $r2 );
            if ( $code >= 200 && $code < 300 ) {
                wp_send_json_success( 'Treatment Type options synced (' . count( $treatment_opts ) . ' options).' );
            } else {
                wp_send_json_error( 'GHL returned HTTP ' . $code . ': ' . ( is_wp_error( $r2 ) ? $r2->get_error_message() : wp_remote_retrieve_body( $r2 ) ) );
            }
        } else {
            // GHL does not allow changing dataType in-place — must delete then recreate.
            $del  = wp_remote_request( "{$base}/locations/{$location_id}/customFields/{$field_id}", [
                'method'  => 'DELETE',
                'headers' => $headers,
                'timeout' => 15,
            ] );
            $del_code = is_wp_error( $del ) ? 0 : wp_remote_retrieve_response_code( $del );
            if ( $del_code < 200 || $del_code >= 300 ) {
                wp_send_json_error( 'Could not delete existing TEXT field (HTTP ' . $del_code . '). Delete it manually in GHL then click again.' );
            }
            // Small delay to let GHL propagate the delete
            sleep( 1 );
            $r2   = wp_remote_post( "{$base}/locations/{$location_id}/customFields", [
                'headers' => $headers,
                'body'    => wp_json_encode( $create_payload ),
                'timeout' => 15,
            ] );
            $code = is_wp_error( $r2 ) ? 0 : wp_remote_retrieve_response_code( $r2 );
            if ( $code >= 200 && $code < 300 ) {
                wp_send_json_success( 'Treatment Type recreated as dropdown with ' . count( $treatment_opts ) . ' options (old TEXT field deleted).' );
            } else {
                wp_send_json_error( 'Deleted old field but could not recreate (HTTP ' . $code . '): ' . ( is_wp_error( $r2 ) ? $r2->get_error_message() : wp_remote_retrieve_body( $r2 ) ) );
            }
        }
    } else {
        // Field doesn't exist — create it fresh
        $r2   = wp_remote_post( "{$base}/locations/{$location_id}/customFields", [
            'headers' => $headers,
            'body'    => wp_json_encode( $create_payload ),
            'timeout' => 15,
        ] );
        $code = is_wp_error( $r2 ) ? 0 : wp_remote_retrieve_response_code( $r2 );
        if ( $code >= 200 && $code < 300 ) {
            wp_send_json_success( 'Treatment Type field created as dropdown with ' . count( $treatment_opts ) . ' options.' );
        } else {
            wp_send_json_error( 'GHL returned HTTP ' . $code . ': ' . ( is_wp_error( $r2 ) ? $r2->get_error_message() : wp_remote_retrieve_body( $r2 ) ) );
        }
    }
}

// ── Sync Treatment Type options: add missing plugin options to GHL without removing existing ones ──
function cfg_ajax_sync_treatment_options() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';
    if ( ! $api_key || ! $location_id ) wp_send_json_error( 'API key or Location ID not configured.' );

    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];
    $base = 'https://services.leadconnectorhq.com';

    // Fetch existing GHL field
    $r = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [ 'headers' => $headers, 'timeout' => 15 ] );
    if ( is_wp_error( $r ) ) wp_send_json_error( $r->get_error_message() );

    $field_id      = null;
    $ghl_options   = [];
    foreach ( json_decode( wp_remote_retrieve_body( $r ), true )['customFields'] ?? [] as $f ) {
        $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ?? '' ) );
        if ( $bare === 'treatment_type' ) {
            $field_id    = $f['id'];
            $ghl_options = $f['options'] ?? [];
            break;
        }
    }

    if ( ! $field_id ) wp_send_json_error( 'Treatment Type field not found in GHL. Use "Fix Treatment Type Dropdown" first to create it.' );

    // Build plugin options list
    $plugin_opts = array_values( array_filter( array_map( 'trim', explode( "\n", $s['treatment_options'] ?? '' ) ) ) );

    // Merge: keep all existing GHL options, append any plugin options not already present (case-insensitive)
    $ghl_lower = array_map( 'strtolower', $ghl_options );
    $added     = [];
    foreach ( $plugin_opts as $opt ) {
        if ( ! in_array( strtolower( $opt ), $ghl_lower, true ) ) {
            $ghl_options[] = $opt;
            $added[]       = $opt;
        }
    }

    if ( empty( $added ) ) {
        wp_send_json_success( 'GHL already has all options from your site (' . count( $ghl_options ) . ' total). Nothing to add.' );
    }

    // PUT merged options back — existing GHL options are preserved
    $r2   = wp_remote_request( "{$base}/locations/{$location_id}/customFields/{$field_id}", [
        'method'  => 'PUT',
        'headers' => $headers,
        'body'    => wp_json_encode( [ 'name' => 'Treatment Type', 'dataType' => 'SINGLE_OPTIONS', 'options' => $ghl_options ] ),
        'timeout' => 15,
    ] );
    $code = is_wp_error( $r2 ) ? 0 : wp_remote_retrieve_response_code( $r2 );
    if ( $code >= 200 && $code < 300 ) {
        wp_send_json_success( 'Added ' . count( $added ) . ' missing option' . ( count( $added ) !== 1 ? 's' : '' ) . ' to GHL: ' . implode( ', ', $added ) . '. GHL now has ' . count( $ghl_options ) . ' options total.' );
    } else {
        wp_send_json_error( 'GHL returned HTTP ' . $code . ': ' . ( is_wp_error( $r2 ) ? $r2->get_error_message() : wp_remote_retrieve_body( $r2 ) ) );
    }
}

// Helper: get stored folder IDs for a location
function cfg_get_folder_ids( $location_id ) {
    return get_option( 'cfg_folder_ids_' . md5( $location_id ), [] );
    // Shape: [ 'Contact Form' => 'xxx', 'Invisalign' => 'yyy', ... ]
}

function cfg_ajax_save_folder_ids() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $location_id = $s['ghl_location_id'] ?? '';
    if ( ! $location_id ) wp_send_json_error( 'Location ID not configured.' );

    $map = [];
    foreach ( [ 'Contact Form', 'Router', 'Invisalign Form', 'Implants Form', 'UTM Forms' ] as $name ) {
        $id = sanitize_text_field( $_POST[ 'folder_' . str_replace( ' ', '_', strtolower( $name ) ) ] ?? '' );
        if ( $id ) $map[ $name ] = $id;
    }
    update_option( 'cfg_folder_ids_' . md5( $location_id ), $map );
    wp_send_json_success( $map );
}

function cfg_ajax_detect_folder_ids() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';
    if ( ! $api_key || ! $location_id ) wp_send_json_error( 'API key or Location ID not configured.' );

    $base    = 'https://services.leadconnectorhq.com';
    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];

    $fr   = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [
        'headers' => $headers, 'timeout' => 15,
    ] );
    if ( is_wp_error( $fr ) ) wp_send_json_error( $fr->get_error_message() );
    $body = json_decode( wp_remote_retrieve_body( $fr ), true );

    // ── 1. Try to match by name from a `folders` key in the response ──
    $target_names = [ 'Contact Form', 'Invisalign Form', 'Implants Form', 'UTM Forms' ];
    $by_name      = [];
    foreach ( $body['folders'] ?? [] as $folder ) {
        if ( ! empty( $folder['id'] ) && ! empty( $folder['name'] ) ) {
            $by_name[ strtolower( trim( $folder['name'] ) ) ] = $folder['id'];
        }
    }

    // ── 2. Collect parentIds from existing fields (fallback) ──
    $parent_ids = [];
    foreach ( $body['customFields'] ?? [] as $f ) {
        if ( ! empty( $f['parentId'] ) ) {
            $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ?? '' ) );
            $parent_ids[ $f['parentId'] ][] = $bare;
        }
    }

    // ── 3. Build matched map: folder name → id ──
    $matched = [];
    foreach ( $target_names as $name ) {
        $key = strtolower( $name );
        if ( isset( $by_name[ $key ] ) ) {
            $matched[ $name ] = $by_name[ $key ];
        }
    }

    $stored = cfg_get_folder_ids( $location_id );

    // If we got matches by name, auto-save them
    if ( ! empty( $matched ) ) {
        $merged = array_merge( $stored, $matched );
        update_option( 'cfg_folder_ids_' . md5( $location_id ), $merged );
        $stored = $merged;
    }

    wp_send_json_success( [
        'detected'   => $parent_ids,
        'by_name'    => $matched,   // folder name → id from API folders key
        'stored'     => $stored,
        'raw_folders'=> $body['folders'] ?? [],  // full raw so JS can show it
    ] );
}

function cfg_ajax_move_ghl_fields() {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = $s['ghl_api_key'] ?? '';
    $location_id = $s['ghl_location_id'] ?? '';
    if ( ! $api_key || ! $location_id ) wp_send_json_error( 'API key or Location ID not configured.' );

    // ── Folder IDs must be stored first ──
    $folder_map = cfg_get_folder_ids( $location_id );
    if ( empty( $folder_map ) ) {
        wp_send_json_error( 'No folder IDs saved yet. Enter and save folder IDs in the Folder IDs section first.' );
    }

    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];
    $base = 'https://services.leadconnectorhq.com';

    // ── Fetch existing GHL fields ──
    $fr = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [
        'headers' => $headers, 'timeout' => 15,
    ] );
    if ( is_wp_error( $fr ) ) wp_send_json_error( $fr->get_error_message() );

    $ghl_fields = [];
    foreach ( json_decode( wp_remote_retrieve_body( $fr ), true )['customFields'] ?? [] as $f ) {
        if ( empty( $f['fieldKey'] ) ) continue;
        $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ) );
        $ghl_fields[ $bare ] = $f;
    }

    $defs    = cfg_ghl_field_definitions( $s );
    $moved   = 0;
    $skipped = 0;
    $errors  = [];

    foreach ( $defs as $group => $fields ) {
        $folder_name = $group;
        $folder_id   = $folder_map[ $folder_name ] ?? null;
        if ( ! $folder_id ) { foreach ( $fields as $f ) $errors[] = $f['key'] . ': no folder ID for "' . $folder_name . '"'; continue; }

        foreach ( $fields as $f ) {
            $bare  = strtolower( $f['key'] );
            if ( ! isset( $ghl_fields[ $bare ] ) ) { $skipped++; continue; }

            $ghl_f = $ghl_fields[ $bare ];
            // Already in the right folder? skip.
            if ( ( $ghl_f['parentId'] ?? null ) === $folder_id ) { $skipped++; continue; }

            $pr    = wp_remote_request( "{$base}/locations/{$location_id}/customFields/{$ghl_f['id']}", [
                'method'  => 'PUT',
                'headers' => $headers,
                'body'    => wp_json_encode( [ 'parentId' => $folder_id ] ),
                'timeout' => 15,
            ] );
            $pcode = is_wp_error( $pr ) ? 0 : wp_remote_retrieve_response_code( $pr );
            if ( $pcode >= 200 && $pcode < 300 ) {
                $moved++;
            } else {
                $pb = is_wp_error( $pr ) ? $pr->get_error_message() : ( json_decode( wp_remote_retrieve_body( $pr ), true )['message'] ?? 'HTTP ' . $pcode );
                $errors[] = $f['key'] . ': ' . $pb;
            }
        }
    }

    wp_send_json_success( [ 'moved' => $moved, 'skipped' => $skipped, 'errors' => $errors ] );
}

// ═══════════════════════════════════════════════════════════════
//  ENTRY LOGGER
// ═══════════════════════════════════════════════════════════════
function cfg_log_entry( $form_type, $first, $last, $email, $phone, $meta = [], $ghl_status = 'ok' ) {
    global $wpdb;
    if ( get_option( 'cfg_entries_db_version' ) !== CFG_ENTRIES_DB_VER ) {
        cfg_create_entries_table();
    }
    $wpdb->insert(
        $wpdb->prefix . 'cfg_entries',
        [
            'form_type'  => $form_type,
            'first_name' => $first,
            'last_name'  => $last,
            'email'      => $email,
            'phone'      => $phone,
            'meta'       => wp_json_encode( $meta ),
            'ghl_status' => $ghl_status,
            'created_at' => current_time( 'mysql' ),
        ],
        [ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
    );

    // ── GHL error alert ──
    if ( $ghl_status === 'error' ) {
        $admin_email = get_option( 'admin_email' );
        $form_labels = [ 'contact' => 'Contact Form', 'aligner' => 'Aligner Quiz', 'implant' => 'Implant Estimator', 'review' => 'Review Form' ];
        $label       = $form_labels[ $form_type ] ?? $form_type;
        wp_mail(
            $admin_email,
            '[Contact Form GHL] GHL submission failed — ' . $label,
            "A form submission failed to reach GoHighLevel.\n\n"
            . "Form: {$label}\n"
            . "Name: {$first} {$last}\n"
            . "Email: {$email}\n"
            . "Phone: {$phone}\n\n"
            . "Check the Entries tab in your WordPress admin for details:\n"
            . admin_url( 'admin.php?page=' . CFG_SLUG . '&cfg_tab=entries' )
        );
    }
}

// ═══════════════════════════════════════════════════════════════
//  DASHBOARD WIDGET
// ═══════════════════════════════════════════════════════════════
add_action( 'wp_dashboard_setup', function () {
    wp_add_dashboard_widget(
        'cfg_dashboard_widget',
        '📋 Contact Form GHL — Submissions',
        'cfg_render_dashboard_widget'
    );
} );

function cfg_render_dashboard_widget() {
    global $wpdb;
    $table  = $wpdb->prefix . 'cfg_entries';
    $today  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE DATE(created_at) = CURDATE()" );
    $week   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)" );
    $month  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)" );
    $last   = $wpdb->get_var( "SELECT created_at FROM {$table} ORDER BY created_at DESC LIMIT 1" );
    $errors = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE ghl_status = 'error' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)" );
    $entries_url = admin_url( 'admin.php?page=' . CFG_SLUG . '&cfg_tab=entries' );
    ?>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:14px;">
        <div style="background:#eff6ff;border-radius:8px;padding:12px 14px;text-align:center;">
            <div style="font-size:24px;font-weight:700;color:#1d4ed8;"><?= $today ?></div>
            <div style="font-size:11px;color:#3b82f6;margin-top:2px;font-weight:600;">TODAY</div>
        </div>
        <div style="background:#f0fdf4;border-radius:8px;padding:12px 14px;text-align:center;">
            <div style="font-size:24px;font-weight:700;color:#16a34a;"><?= $week ?></div>
            <div style="font-size:11px;color:#22c55e;margin-top:2px;font-weight:600;">THIS WEEK</div>
        </div>
        <div style="background:#faf5ff;border-radius:8px;padding:12px 14px;text-align:center;">
            <div style="font-size:24px;font-weight:700;color:#7c3aed;"><?= $month ?></div>
            <div style="font-size:11px;color:#a855f7;margin-top:2px;font-weight:600;">30 DAYS</div>
        </div>
    </div>
    <?php if ( $last ): ?>
    <p style="font-size:12px;color:#6b7280;margin:0 0 6px;">
        Last submission: <strong><?= esc_html( date( 'M j, Y g:ia', strtotime( $last ) ) ) ?></strong>
    </p>
    <?php endif; ?>
    <?php if ( $errors > 0 ): ?>
    <p style="font-size:12px;color:#b91c1c;margin:0 0 10px;">
        ⚠ <?= $errors ?> GHL error<?= $errors > 1 ? 's' : '' ?> in the last 7 days
    </p>
    <?php endif; ?>
    <a href="<?= esc_url( $entries_url ) ?>" style="font-size:12px;color:#2271b1;">View all entries →</a>
    <?php
}

// ═══════════════════════════════════════════════════════════════
//  INTL-TEL-INPUT — country code phone picker (all forms)
// ═══════════════════════════════════════════════════════════════
add_action( 'wp_head', function () {
    echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@18/build/css/intlTelInput.min.css"/>';
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>';
    echo '<style>
        /* Scoped to .cfg-iti — only applies to plugin phone fields */
        .cfg-iti{display:block!important;width:100%!important;}
        .cfg-iti input[type="tel"]{width:100%!important;box-sizing:border-box!important;}
        /* v18 separateDialCode: flag-container is a div (not a button) so Elementor cannot interfere */
        .cfg-iti .iti__flag-container{z-index:10!important;}
        .cfg-iti .iti__selected-flag{background:transparent!important;border-radius:0!important;outline:none!important;box-shadow:none!important;}
        .cfg-iti .iti__flag{border-radius:0!important;box-shadow:1px 1px 3px rgba(0,0,0,.2)!important;}
        .cfg-iti .iti__arrow{border-top-color:#555!important;}
        .cfg-iti .iti__selected-dial-code{font-size:.875rem!important;border-right:1px solid #d1d5db!important;padding-right:8px!important;}
        .cfg-iti .iti-mobile .iti__country-list,.cfg-iti .iti__country-list{border-radius:8px!important;box-shadow:0 4px 16px rgba(0,0,0,.12)!important;background:#fff!important;z-index:9999!important;}
    </style>';
} );

add_action( 'wp_footer', function () {
    ?>
    <script src="https://cdn.jsdelivr.net/npm/intl-tel-input@18/build/js/intlTelInput.min.js"></script>
    <script>
    (function(){
        var ITI_UTILS = 'https://cdn.jsdelivr.net/npm/intl-tel-input@18/build/js/utils.js';

        function cfgFmtNational(el, iti) {
            if (!window.intlTelInputUtils || !el.value.trim()) return;
            var iso  = iti.getSelectedCountryData().iso2;
            var fmt  = intlTelInputUtils.formatNumber(
                el.value, iso, intlTelInputUtils.numberFormat.NATIONAL
            );
            if (fmt) el.value = fmt;
        }

        window.cfgPhoneValid = function(el) {
            if (!el || !el._cfgIti) return true;          // no ITI on this field = skip validation
            if (!el.value.trim()) return true;             // empty: handled by required attr
            if (/[a-z]/i.test(el.value)) return false;     // letters never valid in a phone number
            var digits = el.value.replace(/\D/g, '');
            // Universal sanity: every valid E.164 number on Earth is 7–15 digits.
            if (digits.length < 7 || digits.length > 15) return false;
            // If intl-tel-input utils are loaded, accept ANY valid international format —
            // not just the selected country. A user can paste an Egyptian number while
            // Canada is selected and it will still pass.
            if (window.intlTelInputUtils) {
                if (el._cfgIti.isValidNumber()) return true;
                try {
                    if (intlTelInputUtils.isValidNumber('+' + digits)) return true;
                } catch(e) {}
                return false;
            }
            // utils not loaded → digit-count sanity check above is enough
            return true;
        };

        function cfgInitPhone(el) {
            if (el.dataset.itiDone || !window.intlTelInput) return;
            el.dataset.itiDone = '1';

            var iti = window.intlTelInput(el, {
                initialCountry:    'auto',
                geoIpLookup: function(cb) {
                    fetch('https://ipapi.co/json/')
                        .then(function(r){ return r.json(); })
                        .then(function(d){ cb(d.country_code || 'ca'); })
                        .catch(function(){ cb('ca'); });
                },
                preferredCountries: ['ca', 'us', 'gb'],
                separateDialCode:   true,
                autoPlaceholder:    'polite',
                formatOnDisplay:    true,
                utilsScript:        ITI_UTILS,
            });
            el._cfgIti = iti;

            // Mark wrapper so scoped CSS applies only to plugin phone fields
            var itiWrap = el.closest('.iti');
            if (itiWrap) itiWrap.classList.add('cfg-iti');

            // ITI v18 separateDialCode sets padding-left via inline style (no !important),
            // but stylesheet rules with !important override it. Use a MutationObserver to
            // detect every time ITI updates padding-left and immediately re-apply with !important.
            function cfgFixItiPadding() {
                if (el.style.getPropertyPriority('padding-left') === 'important') return;
                var pl = el.style.paddingLeft;
                if (pl) el.style.setProperty('padding-left', pl, 'important');
            }
            cfgFixItiPadding();
            new MutationObserver(cfgFixItiPadding).observe(el, { attributes: true, attributeFilter: ['style'] });

            // Format on blur
            el.addEventListener('blur', function(){ cfgFmtNational(el, iti); });

            // Strip non-numeric characters and enforce country max length as the user types
            el.addEventListener('input', function() {
                var cur = el.value;

                // Strip anything that isn't a digit, space, dash, or parenthesis
                var clean = cur.replace(/[^\d\s\-\(\)]/g, '');
                if (clean !== cur) { el.value = clean; cur = clean; }

                // Enforce max length based on the country's example number
                if (window.intlTelInputUtils) {
                    var iso = iti.getSelectedCountryData().iso2;
                    var example = intlTelInputUtils.getExampleNumber(iso, true, intlTelInputUtils.numberType.MOBILE);
                    var maxDigits = example ? example.replace(/\D/g, '').length : 15;
                    var digits = cur.replace(/\D/g, '');
                    if (digits.length > maxDigits) {
                        // Trim excess digits from the end
                        var trimmed = '', count = 0;
                        for (var i = 0; i < cur.length; i++) {
                            if (/\d/.test(cur[i])) {
                                if (count < maxDigits) { trimmed += cur[i]; count++; }
                            } else {
                                trimmed += cur[i];
                            }
                        }
                        el.value = trimmed.trimEnd();
                    }
                }
            });

            // Strip duplicate country code on paste (e.g. user pastes "+1 778…" but +1 is already selected)
            el.addEventListener('paste', function(e) {
                var pasted = (e.clipboardData || window.clipboardData).getData('text').trim();
                if (pasted.charAt(0) === '+') {
                    e.preventDefault();
                    iti.setNumber(pasted);
                }
            });

            // Re-format when country changes (padding is handled by MutationObserver above)
            itiWrap && itiWrap.addEventListener('countrychange', function(){
                cfgFmtNational(el, iti);
            });
        }

        document.addEventListener('DOMContentLoaded', function(){
            document.querySelectorAll('input[type="tel"]').forEach(cfgInitPhone);
        });

        // Dynamically added inputs (quiz steps etc.)
        new MutationObserver(function(muts){
            muts.forEach(function(m){
                m.addedNodes.forEach(function(n){
                    if (n.nodeType !== 1) return;
                    (n.querySelectorAll ? n.querySelectorAll('input[type="tel"]') : []).forEach(cfgInitPhone);
                    if (n.matches && n.matches('input[type="tel"]')) cfgInitPhone(n);
                });
            });
        }).observe(document.body, { childList:true, subtree:true });

        // Before any form submit — replace value with full E.164 international number
        document.addEventListener('submit', function(e){
            var ph = e.target.querySelector('input[type="tel"]');
            if (ph && ph._cfgIti) ph.value = ph._cfgIti.getNumber() || ph.value;
        }, true);
    })();
    </script>
    <?php
} );

// ═══════════════════════════════════════════════════════════════
//  REGISTER & SANITIZE
// ═══════════════════════════════════════════════════════════════
add_action( 'admin_init', function () {
    register_setting( CFG_SLUG, CFG_OPTION, [ 'sanitize_callback' => 'cfg_sanitize' ] );
} );

// ═══════════════════════════════════════════════════════════════
//  Auto-provision the "Patient Type" custom field in GHL AND move
//  it into the "Contact Form" folder. Runs once per site the first
//  time an admin loads any admin page after upgrading. Skips
//  silently if the API key or location ID isn't configured yet —
//  will retry on the next admin visit.
// ═══════════════════════════════════════════════════════════════
add_action( 'admin_init', 'cfg_auto_provision_patient_type_field' );
function cfg_auto_provision_patient_type_field() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    // v2: bumped from v1 to re-run and fix folder placement for sites that already
    // got the field but had it dumped outside the Contact Form folder.
    if ( get_option( 'cfg_patient_type_field_v2' ) === '1' ) return;

    $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $api_key     = trim( $s['ghl_api_key']     ?? '' );
    $location_id = trim( $s['ghl_location_id'] ?? '' );
    if ( $api_key === '' || $location_id === '' ) return; // retry when credentials appear

    $headers = [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Version'       => '2021-07-28',
    ];
    $base            = 'https://services.leadconnectorhq.com';
    $desired_options = [ 'New patient', 'Existing patient' ];

    // ── 1) Resolve (or create) the "Contact Form" folder ID FIRST ──
    $folder_id = null;
    $fr = wp_remote_get( "{$base}/locations/{$location_id}/customFieldsFolders", [ 'headers' => $headers, 'timeout' => 15 ] );
    if ( ! is_wp_error( $fr ) && wp_remote_retrieve_response_code( $fr ) < 300 ) {
        $fb = json_decode( wp_remote_retrieve_body( $fr ), true );
        foreach ( ( $fb['folders'] ?? [] ) as $folder ) {
            if ( strtolower( trim( $folder['name'] ?? '' ) ) === 'contact form' ) { $folder_id = $folder['id']; break; }
        }
    }
    if ( ! $folder_id ) {
        $cr = wp_remote_post( "{$base}/locations/{$location_id}/customFieldsFolders", [
            'headers' => $headers,
            'body'    => wp_json_encode( [ 'name' => 'Contact Form' ] ),
            'timeout' => 15,
        ] );
        if ( ! is_wp_error( $cr ) && wp_remote_retrieve_response_code( $cr ) < 300 ) {
            $cb        = json_decode( wp_remote_retrieve_body( $cr ), true );
            $folder_id = $cb['folder']['id'] ?? $cb['id'] ?? null;
        }
    }

    // ── 2) Find (or create) the patient_type field ──
    $r = wp_remote_get( "{$base}/locations/{$location_id}/customFields", [ 'headers' => $headers, 'timeout' => 15 ] );
    if ( is_wp_error( $r ) ) return; // network hiccup — retry next visit
    $code = wp_remote_retrieve_response_code( $r );
    if ( $code === 401 || $code === 403 ) { update_option( 'cfg_patient_type_field_v2', '1' ); return; }
    if ( $code < 200 || $code >= 300 ) return;

    $body     = json_decode( wp_remote_retrieve_body( $r ), true );
    $existing = null;
    foreach ( ( $body['customFields'] ?? [] ) as $f ) {
        $bare = strtolower( preg_replace( '/^contact\./', '', $f['fieldKey'] ?? '' ) );
        if ( $bare === 'patient_type' ) { $existing = $f; break; }
    }

    $field_id = null;
    if ( $existing ) {
        $field_id = $existing['id'] ?? null;
        // Keep options in sync (preserve any admin-added extras)
        $cur_type = $existing['dataType'] ?? 'TEXT';
        $cur_opts = $existing['options']  ?? [];
        if ( $cur_type === 'SINGLE_OPTIONS' ) {
            $missing = array_diff( $desired_options, $cur_opts );
            if ( ! empty( $missing ) ) {
                $merged = array_values( array_unique( array_merge( $cur_opts, $desired_options ) ) );
                wp_remote_request( "{$base}/locations/{$location_id}/customFields/{$field_id}", [
                    'method'  => 'PUT',
                    'headers' => $headers,
                    'body'    => wp_json_encode( [ 'name' => 'Patient Type', 'dataType' => 'SINGLE_OPTIONS', 'options' => $merged ] ),
                    'timeout' => 15,
                ] );
            }
        }
    } else {
        // Create fresh (include parentId — some tenants honor it on create)
        $payload = [
            'name'     => 'Patient Type',
            'fieldKey' => 'patient_type',
            'dataType' => 'SINGLE_OPTIONS',
            'options'  => $desired_options,
            'position' => 0,
        ];
        if ( $folder_id ) $payload['parentId'] = $folder_id;

        $cr = wp_remote_post( "{$base}/locations/{$location_id}/customFields", [
            'headers' => $headers,
            'body'    => wp_json_encode( $payload ),
            'timeout' => 15,
        ] );
        $ccode = is_wp_error( $cr ) ? 0 : wp_remote_retrieve_response_code( $cr );
        if ( $ccode >= 200 && $ccode < 300 ) {
            $cb       = json_decode( wp_remote_retrieve_body( $cr ), true );
            $field_id = $cb['customField']['id'] ?? $cb['id'] ?? null;
        } elseif ( $ccode !== 400 ) {
            return; // real failure — retry next admin visit
        }
    }

    // ── 3) FORCE-MOVE the field into the Contact Form folder ──
    // GHL's create endpoint often ignores parentId. Always follow up with a PUT so
    // the field is guaranteed to end up in the right folder. This is idempotent —
    // safe to run every time; PUT with the same parentId is a no-op.
    if ( $field_id && $folder_id ) {
        wp_remote_request( "{$base}/locations/{$location_id}/customFields/{$field_id}", [
            'method'  => 'PUT',
            'headers' => $headers,
            'body'    => wp_json_encode( [ 'parentId' => $folder_id ] ),
            'timeout' => 15,
        ] );
    }

    update_option( 'cfg_patient_type_field_v2', '1' );
    delete_option( 'cfg_utm_key_map_' . md5( $location_id ) );
}

function cfg_sanitize( $input ) {
    $defaults = cfg_defaults();
    $clean    = [];

    $url_fields = [
        'custom_font_url','success_redirect_url',
        'bm_card1_btn_url','bm_card2_btn_url','bm_card3_btn_url','bm_card4_btn_url','bm_cta_btn1_url','bm_cta_btn2_url',
        'ty_social_url','ty_image_url','alg_success_url','imp_success_url','imp_cta_book_url',
        'imp_intro_btn_url','imp_contact_btn_url','imp_contact_btn2_url','alg_v2_gallery_url',
    ];
    $color_fields = [
        'hero_bg_color','hero_heading_color','hero_subtext_color',
        'primary_color','bg_color','text_color','muted_color','border_color',
        'btn_hover_bg_color','btn_hover_text_color',
        'bm_hero_bg_color','bm_hero_heading_color','bm_hero_subtext_color',
        'bm_cta_bg_color','ty_bg_color','alg_bg_color','alg_accent_color','imp_accent_color',
        // imp extra color fields (none currently, placeholder for future)
    ];
    $textarea_fields = [
        'hero_subheading','terms_text','success_msg','treatment_options',
        'bm_hero_subheading','bm_card1_body','bm_card2_body','bm_card3_body','bm_card4_body','bm_cta_body','ty_body',
        'imp_intro_subtitle','imp_intro_bullets','imp_financing_text','imp_disclaimer','imp_result_subtitle','imp_contact_subtitle','imp_no_price_subtitle',
        'imp_offer_subtext','imp_offer_bullets',
        'imp_contact_consent_text',
        'alg_v2_case_map','alg_v2_included','alg_v2_cases','alg_v2_doctor_photos',
    ];
    $bool_fields = [
        'show_hero','req_first_name','req_last_name','req_email','req_phone',
        'req_treatment','show_treatment','req_patient_type','show_patient_type','show_terms','show_back_link',
        'card_border','card_shadow',
        'spam_honeypot',
        'bm_show_hero','bm_show_cta','bm_show_card3','bm_show_card4',
        'ty_social_show','ty_show_image',
        'imp_show_full_arch','imp_show_financing','imp_hide_header','imp_show_price','imp_single_price','imp_show_insurance',
        'imp_cta_book_enabled','imp_cta_call_enabled','imp_contact_btn2_enabled',
        'imp_intro_trust_show','imp_intro_micro_show','imp_contact_progress_show','imp_contact_consent_show','imp_contact_trust_show',
        'imp_offer_enabled','imp_extract_enabled',
        'alg_hide_page_header',
    ];
    $json_fields = ['imp_router_opts','imp_single_qs','imp_multi_qs','imp_arch_qs','imp_ins_q','imp_result_sections','imp_single_includes','imp_fullarch_includes'];

    // ── Rebuild JSON from UI array inputs ──
    // single includes
    $si_lbls = array_values( $input['imp_single_includes_lbl'] ?? [] );
    $si_chks = $input['imp_single_includes_chk'] ?? [];
    $si_new  = [];
    foreach ( $si_lbls as $i => $lbl ) {
        $lbl = sanitize_text_field( $lbl );
        if ( $lbl !== '' ) $si_new[] = ['label' => $lbl, 'enabled' => ! empty( $si_chks[ $i ] )];
    }
    if ( ! empty( $si_new ) ) $input['imp_single_includes'] = json_encode( $si_new, JSON_UNESCAPED_UNICODE );

    // fullarch includes
    $ai_lbls = array_values( $input['imp_fullarch_includes_lbl'] ?? [] );
    $ai_chks = $input['imp_fullarch_includes_chk'] ?? [];
    $ai_new  = [];
    foreach ( $ai_lbls as $i => $lbl ) {
        $lbl = sanitize_text_field( $lbl );
        if ( $lbl !== '' ) $ai_new[] = ['label' => $lbl, 'enabled' => ! empty( $ai_chks[ $i ] )];
    }
    if ( ! empty( $ai_new ) ) $input['imp_fullarch_includes'] = json_encode( $ai_new, JSON_UNESCAPED_UNICODE );

    // result sections
    $sec_titles = $input['imp_result_sections_title'] ?? [];
    $sec_items  = $input['imp_result_sections_items'] ?? [];
    $secs_new   = [];
    foreach ( $sec_titles as $si => $title ) {
        $title = sanitize_text_field( $title );
        if ( $title === '' ) continue;
        $items = array_values( array_filter( array_map( 'sanitize_text_field', $sec_items[ $si ] ?? [] ), fn($x) => $x !== '' ) );
        $secs_new[] = ['title' => $title, 'items' => $items];
    }
    if ( ! empty( $secs_new ) ) $input['imp_result_sections'] = json_encode( $secs_new, JSON_UNESCAPED_UNICODE );

    $array_int_fields = [ 'imp_landing_pages', 'alg_landing_pages', 'contact_landing_pages' ];

    // ── General loop ──
    foreach ( $defaults as $key => $default ) {
        if ( in_array( $key, $bool_fields ) ) {
            $clean[ $key ] = ! empty( $input[ $key ] ) ? '1' : '0';
        } elseif ( in_array( $key, $color_fields ) ) {
            $clean[ $key ] = sanitize_hex_color( $input[ $key ] ?? '' ) ?: $default;
        } elseif ( in_array( $key, $textarea_fields ) ) {
            $clean[ $key ] = sanitize_textarea_field( $input[ $key ] ?? '' );
        } elseif ( in_array( $key, $url_fields ) ) {
            $clean[ $key ] = esc_url_raw( $input[ $key ] ?? '' );
        } elseif ( in_array( $key, $json_fields ) ) {
            $decoded = json_decode( $input[ $key ] ?? '', true );
            $clean[ $key ] = $decoded !== null ? json_encode( $decoded, JSON_UNESCAPED_UNICODE ) : $default;
        } elseif ( in_array( $key, $array_int_fields ) ) {
            $raw = $input[ $key ] ?? [];
            if ( ! is_array( $raw ) ) $raw = [];
            $clean[ $key ] = array_values( array_filter( array_map( 'absint', $raw ) ) );
        } else {
            $clean[ $key ] = sanitize_text_field( $input[ $key ] ?? $default );
        }
    }
    return $clean;
}

// ═══════════════════════════════════════════════════════════════
//  ADMIN MENU
// ═══════════════════════════════════════════════════════════════
add_action( 'admin_menu', function () {
    add_menu_page(
        'Contact Form GHL', 'Contact Form GHL',
        'manage_options', CFG_SLUG, 'cfg_settings_page',
        'dashicons-feedback', 30
    );
    add_submenu_page( CFG_SLUG, 'Settings — Contact Form GHL', 'Settings', 'manage_options', CFG_SLUG, 'cfg_settings_page' );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( strpos( $hook, CFG_SLUG ) === false ) return;
    wp_enqueue_media();
} );

// ═══════════════════════════════════════════════════════════════
//  SETTINGS PAGE
// ═══════════════════════════════════════════════════════════════
function cfg_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $s     = cfg_get();
    $saved = isset( $_GET['settings-updated'] );
    ?>
    <div class="wrap">
    <h1 style="display:flex;align-items:center;gap:14px;margin-bottom:18px;">
        <span style="flex-shrink:0;display:inline-block;width:48px;height:48px;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.18);overflow:hidden;line-height:0;"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="48" height="48"><defs><linearGradient id="cfg-bg" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" style="stop-color:#0f172a"/><stop offset="100%" style="stop-color:#1e293b"/></linearGradient><linearGradient id="cfg-acc" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" style="stop-color:#f59e0b"/><stop offset="100%" style="stop-color:#ef4444"/></linearGradient></defs><rect width="256" height="256" rx="40" fill="url(#cfg-bg)"/><rect x="22" y="54" width="88" height="112" rx="10" fill="#1e3a5f"/><rect x="22" y="54" width="88" height="112" rx="10" fill="none" stroke="#334155" stroke-width="1.5"/><rect x="34" y="76" width="64" height="7" rx="3.5" fill="#475569"/><rect x="34" y="91" width="64" height="7" rx="3.5" fill="#334155"/><rect x="34" y="108" width="40" height="7" rx="3.5" fill="#475569"/><rect x="34" y="123" width="64" height="7" rx="3.5" fill="#334155"/><rect x="34" y="138" width="50" height="7" rx="3.5" fill="#475569"/><rect x="34" y="152" width="64" height="4" rx="2" fill="url(#cfg-acc)" opacity="0.6"/><line x1="118" y1="110" x2="140" y2="110" stroke="url(#cfg-acc)" stroke-width="3" stroke-linecap="round"/><polyline points="133,103 141,110 133,117" fill="none" stroke="url(#cfg-acc)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><rect x="146" y="78" width="88" height="64" rx="10" fill="url(#cfg-acc)"/><text x="190" y="121" font-family="Arial Black,Arial,sans-serif" font-weight="900" font-size="26" fill="#0f172a" text-anchor="middle" letter-spacing="-1">GHL</text><text x="128" y="193" font-family="Arial,sans-serif" font-weight="700" font-size="13" fill="#94a3b8" text-anchor="middle" letter-spacing="2">CONTACT FORM</text><text x="128" y="212" font-family="Arial,sans-serif" font-size="10" fill="#475569" text-anchor="middle" letter-spacing="1.5">INTEGRATION</text><circle cx="128" cy="232" r="3" fill="url(#cfg-acc)" opacity="0.7"/><circle cx="118" cy="232" r="2" fill="#475569" opacity="0.5"/><circle cx="138" cy="232" r="2" fill="#475569" opacity="0.5"/></svg></span>
        <span style="font-size:20px;font-weight:600;color:#1d2327;">Contact Form Settings</span>
    </h1>
    <?php if ( $saved ): ?>
    <div class="notice notice-success is-dismissible"><p><strong>Settings saved.</strong></p></div>
    <?php endif; ?>

    <style>
    .imp-section-icon i{font-size:15px;}
    /* ════════════════════════════════
       LAYOUT
    ════════════════════════════════ */
    #cfg-root{display:flex;align-items:flex-start;gap:0;margin:16px 0 0 -20px;min-height:85vh;}

    /* ════════════════════════════════
       SIDEBAR
    ════════════════════════════════ */
    .cfg-sidebar{
        width:220px;flex-shrink:0;
        background:#16181d;
        border-radius:10px 0 0 10px;
        padding:0 0 28px;
        position:sticky;top:32px;
        align-self:flex-start;
        overflow:hidden;
    }
    .cfg-sidebar-brand{
        display:flex;align-items:center;gap:11px;
        padding:20px 18px 17px;
        background:linear-gradient(180deg,#1e2128 0%,#16181d 100%);
        border-bottom:1px solid rgba(255,255,255,.06);
        margin-bottom:8px;
    }
    .cfg-brand-icon{
        width:34px;height:34px;border-radius:8px;
        background:linear-gradient(135deg,#3b82f6,#1d4ed8);
        display:flex;align-items:center;justify-content:center;
        font-size:10px;font-weight:800;color:#fff;letter-spacing:.03em;flex-shrink:0;
        box-shadow:0 2px 8px rgba(59,130,246,.35);
    }
    .cfg-brand-name{font-size:13px;font-weight:700;color:#fff;line-height:1.25;}
    .cfg-brand-sub{font-size:10px;color:rgba(255,255,255,.32);margin-top:2px;letter-spacing:.02em;}
    /* ── Group ── */
    .cfg-nav-group{margin:0 8px 2px;}
    .cfg-nav-group-hdr{
        display:flex;align-items:center;justify-content:space-between;
        padding:8px 10px;border-radius:6px;
        font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.09em;
        color:rgba(255,255,255,.35);
        cursor:pointer;transition:background .15s,color .15s;
        user-select:none;
    }
    .cfg-nav-group-hdr:hover{background:rgba(255,255,255,.05);color:rgba(255,255,255,.6);}
    .cfg-nav-group-hdr.open{color:rgba(255,255,255,.55);}
    .cfg-nav-arr{transition:transform .2s;flex-shrink:0;opacity:.5;}
    .cfg-nav-group-hdr.open .cfg-nav-arr{transform:rotate(90deg);opacity:.8;}
    .cfg-nav-group-body{overflow:hidden;transition:max-height .25s ease;}
    /* ── Item ── */
    .cfg-nav-item{
        display:flex;align-items:center;gap:9px;
        padding:7px 10px 7px 14px;
        border-radius:6px;
        font-size:12.5px;color:rgba(255,255,255,.55);
        cursor:pointer;transition:background .15s,color .15s;
        user-select:none;position:relative;
    }
    .cfg-nav-item:hover{background:rgba(255,255,255,.07);color:rgba(255,255,255,.88);}
    .cfg-nav-item.active{
        background:rgba(59,130,246,.18);
        color:#fff;font-weight:600;
    }
    .cfg-nav-item.active::before{
        content:'';position:absolute;left:0;top:20%;bottom:20%;
        width:2px;background:#3b82f6;border-radius:2px;
    }
    .cfg-nav-item-icon{width:15px;height:15px;opacity:.6;flex-shrink:0;}
    .cfg-nav-item.active .cfg-nav-item-icon{opacity:1;}
    /* ── Standalone items (outside groups) ── */
    .cfg-nav-standalone{margin:2px 8px;}
    /* ── Separator ── */
    .cfg-nav-sep{border:none;border-top:1px solid rgba(255,255,255,.06);margin:10px 14px;}
    /* ── Data section ── */
    .cfg-nav-section-label{
        padding:12px 18px 5px;
        font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;
        color:rgba(255,255,255,.28);
    }

    /* ════════════════════════════════
       MAIN CONTENT
    ════════════════════════════════ */
    .cfg-main{flex:1;min-width:0;}

    /* ════════════════════════════════
       PANELS
    ════════════════════════════════ */
    .cfg-panel{
        display:none;
        background:#fff;
        border:1px solid #e2e4e9;
        border-left:none;
        border-radius:0 10px 10px 0;
        min-height:580px;
        overflow:hidden;
    }
    .cfg-panel.active{display:block;}
    .cfg-panel-hdr{
        padding:22px 32px 18px;
        border-bottom:1px solid #f1f3f6;
        background:linear-gradient(180deg,#fafbfc 0%,#fff 100%);
    }
    .cfg-panel-hdr h2{margin:0 0 3px;font-size:17px;font-weight:700;color:#0f172a;}
    .cfg-panel-hdr p{margin:0;font-size:12.5px;color:#6b7280;}
    .cfg-panel-body{padding:26px 32px 32px;}
    /* ── Save bar ── */
    #cfg-save-bar{
        background:#fafbfc;
        border:1px solid #e2e4e9;border-left:none;border-top:1px solid #e2e4e9;
        border-radius:0 0 10px 0;
        padding:14px 32px;
    }

    /* ════════════════════════════════
       FORM ELEMENTS
    ════════════════════════════════ */
    .cfg-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px 28px;}
    .cfg-full{grid-column:span 2;}
    .cfg-field{display:flex;flex-direction:column;gap:6px;}
    .cfg-field label{font-weight:600;font-size:12.5px;color:#374151;letter-spacing:.01em;}
    .cfg-field input[type=text],.cfg-field input[type=url],.cfg-field input[type=password],.cfg-field select,.cfg-field textarea{
        width:100%;padding:8px 12px;
        border:1px solid #d1d5db;border-radius:6px;
        font-size:13px;background:#fff;
        transition:border-color .15s,box-shadow .15s;color:#111827;
        box-shadow:0 1px 2px rgba(0,0,0,.04);
    }
    .cfg-field input:focus,.cfg-field select:focus,.cfg-field textarea:focus{
        border-color:#3b82f6;outline:none;box-shadow:0 0 0 3px rgba(59,130,246,.12);
    }
    .cfg-field textarea{min-height:80px;font-family:monospace;resize:vertical;line-height:1.55;}
    .cfg-desc{color:#6b7280;font-size:11.5px;line-height:1.55;margin-top:1px;}
    /* ── Toggle rows ── */
    .cfg-toggle-row{
        display:flex;align-items:center;gap:12px;
        padding:11px 0;border-bottom:1px solid #f3f4f6;
    }
    .cfg-toggle-row:last-child{border-bottom:none;}
    .cfg-toggle-row label{flex:1;font-size:13px;cursor:pointer;color:#1d2327;}
    .cfg-toggle-row input[type=checkbox]{width:16px;height:16px;cursor:pointer;accent-color:#3b82f6;}
    /* ── Section titles ── */
    .cfg-section-title{
        display:flex;align-items:center;gap:9px;
        font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;
        color:#374151;margin:28px 0 16px;
    }
    .cfg-section-title::before{
        content:'';display:inline-block;
        width:3px;height:14px;border-radius:2px;
        background:linear-gradient(180deg,#3b82f6,#1d4ed8);
        flex-shrink:0;
    }
    .cfg-section-title:first-child{margin-top:0;}
    /* ── Card sections ── */
    .cfg-card-section{
        background:#fafafa;
        border:1px solid #e5e7eb;
        border-radius:8px;
        padding:18px 22px;
        margin-bottom:16px;
        box-shadow:0 1px 3px rgba(0,0,0,.03);
    }
    .cfg-card-section h4{
        margin:0 0 14px;font-size:13px;font-weight:700;color:#111827;
        display:flex;align-items:center;gap:7px;
    }
    /* ── Colors ── */
    .cfg-color-row{display:flex;align-items:center;gap:8px;}
    .cfg-color-row input[type=color]{width:42px;height:36px;padding:2px;border:1px solid #d1d5db;border-radius:6px;cursor:pointer;flex-shrink:0;}
    .cfg-color-row input[type=text]{flex:1;}
    /* ── Badges ── */
    .cfg-badge{
        display:inline-block;background:#eff6ff;color:#2563eb;
        padding:1px 8px;border-radius:10px;font-size:10.5px;font-weight:600;
        margin-left:5px;vertical-align:middle;
    }
    </style>

    <div id="cfg-root">

    <!-- ── Sidebar ── -->
    <div class="cfg-sidebar">
        <div class="cfg-sidebar-brand">
            <div class="cfg-brand-icon">GHL</div>
            <div>
                <div class="cfg-brand-name">Contact Form</div>
                <div class="cfg-brand-sub">GoHighLevel</div>
            </div>
        </div>

        <!-- ── Group: General ── -->
        <div class="cfg-nav-group" id="cfg-grp-general">
            <div class="cfg-nav-group-hdr open" onclick="cfgToggleGroup('general')">
                <span>General</span>
                <svg class="cfg-nav-arr" width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><path d="M3 2l4 3-4 3z"/></svg>
            </div>
            <div class="cfg-nav-group-body" id="cfg-grpb-general" style="max-height:200px;">
                <div class="cfg-nav-item active" onclick="cfgTab(this,'ghl')" data-group="general">GHL + Security</div>
                <div class="cfg-nav-item"        onclick="cfgTab(this,'design')" data-group="general">Design</div>
            </div>
        </div>

        <!-- ── Group: Forms ── -->
        <div class="cfg-nav-group" id="cfg-grp-forms">
            <div class="cfg-nav-group-hdr" onclick="cfgToggleGroup('forms')">
                <span>Forms</span>
                <svg class="cfg-nav-arr" width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><path d="M3 2l4 3-4 3z"/></svg>
            </div>
            <div class="cfg-nav-group-body" id="cfg-grpb-forms" style="max-height:0;">
                <div class="cfg-nav-item" onclick="cfgTab(this,'form')" data-group="forms">Contact Form</div>
                <div class="cfg-nav-item" onclick="cfgTab(this,'bm')" data-group="forms">Booking Method</div>
                <div class="cfg-nav-item" onclick="cfgTab(this,'ty')" data-group="forms">Thank You Page</div>
                <div class="cfg-nav-item" onclick="cfgTab(this,'rv')" data-group="forms">Review Form</div>
            </div>
        </div>

        <!-- ── Group: Estimators ── -->
        <div class="cfg-nav-group" id="cfg-grp-est">
            <div class="cfg-nav-group-hdr" onclick="cfgToggleGroup('est')">
                <span>Estimators</span>
                <svg class="cfg-nav-arr" width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><path d="M3 2l4 3-4 3z"/></svg>
            </div>
            <div class="cfg-nav-group-body" id="cfg-grpb-est" style="max-height:0;">
                <div class="cfg-nav-item" onclick="cfgTab(this,'alg')" data-group="est">Aligner Form</div>
                <div class="cfg-nav-item" onclick="cfgTab(this,'imp')" data-group="est">Implant Estimator</div>
            </div>
        </div>

        <!-- ── Group: Reference ── -->
        <div class="cfg-nav-group" id="cfg-grp-ref">
            <div class="cfg-nav-group-hdr" onclick="cfgToggleGroup('ref')">
                <span>Reference</span>
                <svg class="cfg-nav-arr" width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><path d="M3 2l4 3-4 3z"/></svg>
            </div>
            <div class="cfg-nav-group-body" id="cfg-grpb-ref" style="max-height:0;">
                <div class="cfg-nav-item" onclick="cfgTab(this,'guide')" data-group="ref">Setup Guide</div>
                <div class="cfg-nav-item" onclick="cfgTab(this,'ghl_fields')" data-group="ref">GHL Fields</div>
                <div class="cfg-nav-item" onclick="cfgTab(this,'locations')" data-group="ref">Form Locations</div>
            </div>
        </div>

        <hr class="cfg-nav-sep"/>

        <div class="cfg-nav-section-label">Data</div>
        <div class="cfg-nav-standalone">
            <div class="cfg-nav-item" onclick="cfgTab(this,'entries')">Entries</div>
            <div class="cfg-nav-item" onclick="cfgTab(this,'analytics')">Analytics</div>
        </div>
    </div>

    <!-- ── Main ── -->
    <div class="cfg-main">
    <form method="post" action="options.php">
    <?php settings_fields( CFG_SLUG ); ?>

    <!-- ═══ GHL + SECURITY TAB ═══ -->
    <div id="cfg-ghl" class="cfg-panel active">
        <div class="cfg-panel-hdr">
            <h2>GHL + Security</h2>
            <p>Connect your GoHighLevel account and configure spam protection.</p>
        </div>
        <div class="cfg-panel-body">
        <div class="cfg-section-title">GoHighLevel API</div>
        <p class="cfg-desc">API credentials are stored server-side only and are never sent to the browser.</p>
        <div class="cfg-grid" style="margin-top:14px;">
            <div class="cfg-field">
                <label>API Key / Bearer Token</label>
                <input type="password" name="<?= CFG_OPTION ?>[ghl_api_key]" value="<?= esc_attr( $s['ghl_api_key'] ) ?>" placeholder="eyJhbGci..." autocomplete="off"/>
                <span class="cfg-desc">Settings → API → Private Integrations in GHL. Use a location-level token.</span>
            </div>
            <div class="cfg-field">
                <label>Location ID</label>
                <input type="text" name="<?= CFG_OPTION ?>[ghl_location_id]" value="<?= esc_attr( $s['ghl_location_id'] ) ?>" placeholder="AbCdEfGhIj123"/>
                <span class="cfg-desc">GHL → Settings → Business Profile → Location ID.</span>
            </div>
        </div>
        <?php if ( ! empty( $s['ghl_api_key'] ) && ! empty( $s['ghl_location_id'] ) ): ?>
        <p><span style="color:#15803d;font-weight:600;">✔ GHL credentials are configured.</span></p>
        <?php else: ?>
        <p><span style="color:#b91c1c;font-weight:600;">⚠ GHL credentials not yet set — form submissions will return an error.</span></p>
        <?php endif; ?>

        <div class="cfg-section-title">Spam Protection</div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="spam_honeypot" name="<?= CFG_OPTION ?>[spam_honeypot]" value="1" <?= checked( $s['spam_honeypot'], '1', false ) ?>/>
            <label for="spam_honeypot"><strong>Honeypot field</strong> — hidden field that bots fill in, real users never see it (recommended, zero friction)</label>
        </div>
        <div class="cfg-grid" style="margin-top:12px;">
            <div class="cfg-field">
                <label>reCAPTCHA v3 Site Key <span class="cfg-badge">optional</span></label>
                <input type="text" name="<?= CFG_OPTION ?>[spam_recaptcha_site]" value="<?= esc_attr( $s['spam_recaptcha_site'] ) ?>" placeholder="6Lc..."/>
                <span class="cfg-desc">Leave blank to disable reCAPTCHA. Get keys at google.com/recaptcha.</span>
            </div>
            <div class="cfg-field">
                <label>reCAPTCHA v3 Secret Key</label>
                <input type="password" name="<?= CFG_OPTION ?>[spam_recaptcha_secret]" value="<?= esc_attr( $s['spam_recaptcha_secret'] ) ?>" placeholder="6Lc..." autocomplete="off"/>
                <span class="cfg-desc">Server-side secret — never visible in the browser.</span>
            </div>
        </div>

        <div class="cfg-section-title">Shortcodes</div>
        <table style="border-collapse:collapse;width:100%;">
            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-family:monospace;font-size:13px;border:1px solid #e5e5e5;">[contact_form_ghl]</td><td style="padding:8px 12px;font-size:13px;border:1px solid #e5e5e5;">Full contact form page — hero + form card + back link</td></tr>
            <tr><td style="padding:8px 12px;font-family:monospace;font-size:13px;border:1px solid #e5e5e5;">[contact_form_embed]</td><td style="padding:8px 12px;font-size:13px;border:1px solid #e5e5e5;">Form card only — embed on any page without the hero</td></tr>
            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-family:monospace;font-size:13px;border:1px solid #e5e5e5;">[booking_method_ghl]</td><td style="padding:8px 12px;font-size:13px;border:1px solid #e5e5e5;">Booking method choice page (Call vs Text)</td></tr>
            <tr><td style="padding:8px 12px;font-family:monospace;font-size:13px;border:1px solid #e5e5e5;">[thank_you_ghl]</td><td style="padding:8px 12px;font-size:13px;border:1px solid #e5e5e5;">Post-submission thank you / confirmation page</td></tr>
            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-family:monospace;font-size:13px;border:1px solid #e5e5e5;">[aligner_form_ghl]</td><td style="padding:8px 12px;font-size:13px;border:1px solid #e5e5e5;">Multi-step animated clear aligner estimate quiz</td></tr>
            <tr><td style="padding:8px 12px;font-family:monospace;font-size:13px;border:1px solid #e5e5e5;">[implant_estimator_ghl]</td><td style="padding:8px 12px;font-size:13px;border:1px solid #e5e5e5;">Multi-step dental implant cost estimator with dynamic price calculation</td></tr>
            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-family:monospace;font-size:13px;border:1px solid #e5e5e5;">[cfg_review_form]</td><td style="padding:8px 12px;font-size:13px;border:1px solid #e5e5e5;">Patient review collector — guides happy patients (4–5 stars) to Google/Facebook/Yelp, captures private feedback from unhappy ones (1–3 stars)</td></tr>
        </table>
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ═══ DESIGN TAB ═══ -->
    <div id="cfg-design" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Design</h2>
            <p>Customize colors, typography, and visual style across all forms.</p>
        </div>
        <div class="cfg-panel-body">
        <p class="cfg-desc">These design settings apply to all three shortcode pages.</p>
        <div class="cfg-section-title">Colors</div>
        <div class="cfg-grid">
        <?php foreach ( [
            'primary_color' => 'Primary / Accent Color',
            'bg_color'      => 'Card / Page Background',
            'text_color'    => 'Body Text',
            'muted_color'   => 'Muted / Label Text',
            'border_color'  => 'Borders',
        ] as $key => $lbl ): ?>
            <div class="cfg-field">
                <label><?= $lbl ?></label>
                <div class="cfg-color-row">
                    <input type="color" id="c_<?= $key ?>" value="<?= esc_attr( $s[ $key ] ) ?>" oninput="syncColor('<?= $key ?>',this.value)"/>
                    <input type="text"  id="<?= $key ?>" name="<?= CFG_OPTION ?>[<?= $key ?>]" value="<?= esc_attr( $s[ $key ] ) ?>" maxlength="7" oninput="syncPicker('c_<?= $key ?>',this.value)"/>
                </div>
            </div>
        <?php endforeach; ?>
        </div>

        <div class="cfg-section-title">Button Hover Effect</div>
        <div class="cfg-grid">
            <div class="cfg-field">
                <label>Hover Background Color <span class="cfg-badge">optional</span></label>
                <div class="cfg-color-row">
                    <input type="color" id="c_btn_hover_bg_color" value="<?= esc_attr( $s['btn_hover_bg_color'] ?: $s['primary_color'] ) ?>" oninput="syncColor('btn_hover_bg_color',this.value)"/>
                    <input type="text" id="btn_hover_bg_color" name="<?= CFG_OPTION ?>[btn_hover_bg_color]" value="<?= esc_attr( $s['btn_hover_bg_color'] ) ?>" maxlength="7" placeholder="Default: darken primary" oninput="syncPicker('c_btn_hover_bg_color',this.value)"/>
                </div>
                <span class="cfg-desc">Leave blank to use the default brightness effect on hover.</span>
            </div>
            <div class="cfg-field">
                <label>Hover Text Color <span class="cfg-badge">optional</span></label>
                <div class="cfg-color-row">
                    <input type="color" id="c_btn_hover_text_color" value="<?= esc_attr( $s['btn_hover_text_color'] ?: '#ffffff' ) ?>" oninput="syncColor('btn_hover_text_color',this.value)"/>
                    <input type="text" id="btn_hover_text_color" name="<?= CFG_OPTION ?>[btn_hover_text_color]" value="<?= esc_attr( $s['btn_hover_text_color'] ) ?>" maxlength="7" placeholder="Default: #ffffff" oninput="syncPicker('c_btn_hover_text_color',this.value)"/>
                </div>
                <span class="cfg-desc">Leave blank to keep white text on hover.</span>
            </div>
        </div>

        <div class="cfg-section-title">Typography</div>
        <div class="cfg-grid">
            <div class="cfg-field">
                <label>Font Family</label>
                <select name="<?= CFG_OPTION ?>[font_family]" id="cfg_font_sel" onchange="document.getElementById('cfg_custom_font_row').style.display=this.value==='custom'?'grid':'none'">
                    <?php foreach ( [
                        'system' => 'System Default', 'inter' => 'Inter', 'roboto' => 'Roboto',
                        'open-sans' => 'Open Sans', 'lato' => 'Lato', 'poppins' => 'Poppins',
                        'montserrat' => 'Montserrat', 'custom' => 'Custom Google Font',
                    ] as $v => $l ): ?>
                    <option value="<?= $v ?>" <?= selected( $s['font_family'], $v, false ) ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cfg-field">
                <label>Normal Font Weight</label>
                <select name="<?= CFG_OPTION ?>[font_weight_normal]">
                    <?php foreach ( [ '300' => 'Light (300)', '400' => 'Regular (400)', '500' => 'Medium (500)' ] as $w => $wl ): ?>
                    <option value="<?= $w ?>" <?= selected( $s['font_weight_normal'], $w, false ) ?>><?= $wl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="cfg_custom_font_row" class="cfg-grid cfg-full" style="display:<?= $s['font_family'] === 'custom' ? 'grid' : 'none' ?>;margin:0;">
                <div class="cfg-field">
                    <label>Google Fonts Embed URL</label>
                    <input type="url" name="<?= CFG_OPTION ?>[custom_font_url]" value="<?= esc_url( $s['custom_font_url'] ) ?>" placeholder="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600&display=swap"/>
                </div>
                <div class="cfg-field">
                    <label>CSS Font Name</label>
                    <input type="text" name="<?= CFG_OPTION ?>[custom_font_name]" value="<?= esc_attr( $s['custom_font_name'] ) ?>" placeholder="Nunito"/>
                    <span class="cfg-desc">Exact name as written in font-family.</span>
                </div>
            </div>
            <div class="cfg-field">
                <label>Bold / Label Font Weight</label>
                <select name="<?= CFG_OPTION ?>[font_weight_bold]">
                    <?php foreach ( [ '500' => 'Medium (500)', '600' => 'Semi-Bold (600)', '700' => 'Bold (700)' ] as $w => $wl ): ?>
                    <option value="<?= $w ?>" <?= selected( $s['font_weight_bold'], $w, false ) ?>><?= $wl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="cfg-section-title">Card & Input Style</div>
        <div class="cfg-grid">
            <div class="cfg-field">
                <label>Card Border Radius (px)</label>
                <input type="text" name="<?= CFG_OPTION ?>[card_radius]" value="<?= esc_attr( $s['card_radius'] ) ?>" maxlength="4"/>
            </div>
            <div class="cfg-field">
                <label>Input Border Radius (px)</label>
                <input type="text" name="<?= CFG_OPTION ?>[input_radius]" value="<?= esc_attr( $s['input_radius'] ) ?>" maxlength="4"/>
            </div>
            <div class="cfg-field">
                <label>Button Border Radius (px)</label>
                <input type="text" name="<?= CFG_OPTION ?>[btn_radius]" value="<?= esc_attr( $s['btn_radius'] ) ?>" maxlength="4"/>
            </div>
            <div class="cfg-field">
                <label>Page Top Padding (rem) <span class="cfg-badge">all shortcode pages</span></label>
                <input type="number" name="<?= CFG_OPTION ?>[page_top_padding]" value="<?= esc_attr( $s['page_top_padding'] ) ?>" min="0" max="30" step="0.5" style="width:80px;"/>
                <span class="cfg-desc">rem — controls top spacing on contact form, booking, and thank-you pages. Default: 7</span>
            </div>
            <div class="cfg-toggle-row">
                <input type="checkbox" id="card_border" name="<?= CFG_OPTION ?>[card_border]" value="1" <?= checked( $s['card_border'], '1', false ) ?>/>
                <label for="card_border">Show border on cards</label>
            </div>
            <div class="cfg-toggle-row">
                <input type="checkbox" id="card_shadow" name="<?= CFG_OPTION ?>[card_shadow]" value="1" <?= checked( $s['card_shadow'], '1', false ) ?>/>
                <label for="card_shadow">Show drop shadow on cards</label>
            </div>
        </div>
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ═══ CONTACT FORM TAB ═══ -->
    <div id="cfg-form" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Contact Form</h2>
            <p>Configure the hero section, form fields, and back link.</p>
        </div>
        <div class="cfg-panel-body">
        <div class="cfg-section-title">Hero Section</div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="show_hero" name="<?= CFG_OPTION ?>[show_hero]" value="1" <?= checked( $s['show_hero'], '1', false ) ?>/>
            <label for="show_hero">Show hero banner above the form</label>
        </div>
        <div class="cfg-grid" style="margin-top:12px;">
            <div class="cfg-field">
                <label>Eyebrow Label</label>
                <input type="text" name="<?= CFG_OPTION ?>[hero_eyebrow]" value="<?= esc_attr( $s['hero_eyebrow'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>H1 Heading</label>
                <input type="text" name="<?= CFG_OPTION ?>[hero_heading]" value="<?= esc_attr( $s['hero_heading'] ) ?>"/>
            </div>
            <div class="cfg-field cfg-full">
                <label>Subheading Paragraph</label>
                <textarea name="<?= CFG_OPTION ?>[hero_subheading]"><?= esc_textarea( $s['hero_subheading'] ) ?></textarea>
            </div>
            <div class="cfg-field">
                <label>Hero Background Color</label>
                <div class="cfg-color-row">
                    <input type="color" id="c_hero_bg_color" value="<?= esc_attr( $s['hero_bg_color'] ) ?>" oninput="syncColor('hero_bg_color',this.value)"/>
                    <input type="text" id="hero_bg_color" name="<?= CFG_OPTION ?>[hero_bg_color]" value="<?= esc_attr( $s['hero_bg_color'] ) ?>" maxlength="7" oninput="syncPicker('c_hero_bg_color',this.value)"/>
                </div>
            </div>
            <div class="cfg-field">
                <label>Hero Heading Color <span style="font-weight:400;color:#9ca3af;">(leave blank = global text color)</span></label>
                <div class="cfg-color-row">
                    <input type="color" id="c_hero_heading_color" value="<?= esc_attr( $s['hero_heading_color'] ?: '#000000' ) ?>" oninput="syncColor('hero_heading_color',this.value)"/>
                    <input type="text" id="hero_heading_color" name="<?= CFG_OPTION ?>[hero_heading_color]" value="<?= esc_attr( $s['hero_heading_color'] ) ?>" maxlength="7" placeholder="e.g. #1a1a2e" oninput="syncPicker('c_hero_heading_color',this.value)"/>
                </div>
            </div>
            <div class="cfg-field">
                <label>Hero Subtext Color <span style="font-weight:400;color:#9ca3af;">(eyebrow + subtitle — leave blank = global muted color)</span></label>
                <div class="cfg-color-row">
                    <input type="color" id="c_hero_subtext_color" value="<?= esc_attr( $s['hero_subtext_color'] ?: '#6b7280' ) ?>" oninput="syncColor('hero_subtext_color',this.value)"/>
                    <input type="text" id="hero_subtext_color" name="<?= CFG_OPTION ?>[hero_subtext_color]" value="<?= esc_attr( $s['hero_subtext_color'] ) ?>" maxlength="7" placeholder="e.g. #6b7280" oninput="syncPicker('c_hero_subtext_color',this.value)"/>
                </div>
            </div>
        </div>

        <div class="cfg-section-title">Field Settings</div>
        <?php foreach ( [
            'req_first_name'   => 'First Name required',
            'req_last_name'    => 'Last Name required',
            'req_email'        => 'Email required',
            'req_phone'        => 'Phone required',
            'req_treatment'    => 'Treatment Type required',
            'req_patient_type' => 'Patient Type required',
        ] as $key => $lbl ): ?>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="<?= $key ?>" name="<?= CFG_OPTION ?>[<?= $key ?>]" value="1" <?= checked( $s[ $key ], '1', false ) ?>/>
            <label for="<?= $key ?>"><?= $lbl ?></label>
        </div>
        <?php endforeach; ?>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="show_treatment" name="<?= CFG_OPTION ?>[show_treatment]" value="1" <?= checked( $s['show_treatment'], '1', false ) ?>/>
            <label for="show_treatment">Show Treatment Type dropdown</label>
        </div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="show_patient_type" name="<?= CFG_OPTION ?>[show_patient_type]" value="1" <?= checked( $s['show_patient_type'], '1', false ) ?>/>
            <label for="show_patient_type">Show New / Existing patient bubbles</label>
        </div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="show_terms" name="<?= CFG_OPTION ?>[show_terms]" value="1" <?= checked( $s['show_terms'], '1', false ) ?>/>
            <label for="show_terms">Show Terms / Consent checkbox</label>
        </div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="show_back_link" name="<?= CFG_OPTION ?>[show_back_link]" value="1" <?= checked( $s['show_back_link'], '1', false ) ?>/>
            <label for="show_back_link">Show back link below the form</label>
        </div>

        <div class="cfg-section-title">Treatment Options</div>
        <div class="cfg-field">
            <label>Options <span class="cfg-badge">one per line</span></label>
            <textarea name="<?= CFG_OPTION ?>[treatment_options]" style="min-height:160px;"><?= esc_textarea( $s['treatment_options'] ) ?></textarea>
        </div>

        <div class="cfg-section-title">Text & Labels</div>
        <div class="cfg-grid">
            <div class="cfg-field">
                <label>Contact Phone <span class="cfg-badge">shown in error messages</span></label>
                <input type="text" name="<?= CFG_OPTION ?>[phone_number]" value="<?= esc_attr( $s['phone_number'] ) ?>"/>
                <span class="cfg-desc">"Something went wrong. Please call us at …"</span>
            </div>
            <div class="cfg-field">
                <label>Submit Button Text</label>
                <input type="text" name="<?= CFG_OPTION ?>[btn_text]" value="<?= esc_attr( $s['btn_text'] ) ?>"/>
            </div>
            <div class="cfg-field cfg-full">
                <label>Terms / Consent Text</label>
                <textarea name="<?= CFG_OPTION ?>[terms_text]"><?= esc_textarea( $s['terms_text'] ) ?></textarea>
            </div>
            <div class="cfg-field cfg-full">
                <label>Success Redirect URL <span class="cfg-badge">after submit</span></label>
                <input type="text" name="<?= CFG_OPTION ?>[success_redirect_url]" value="<?= esc_attr( $s['success_redirect_url'] ) ?>" placeholder="/thank-you"/>
                <span class="cfg-desc">User is redirected here after successful submission. Leave blank to show the fallback message below.</span>
            </div>
            <div class="cfg-field cfg-full">
                <label>Landing Pages <span style="font-weight:400;color:#9ca3af;">— marketing pages that lead to this form (Home is allowed)</span></label>
                <?php
                $ct_lp = array_map( 'intval', (array)( $s['contact_landing_pages'] ?? [] ) );
                $ct_all_pages = get_pages( [ 'sort_column' => 'post_title', 'sort_order' => 'ASC' ] );
                ?>
                <select name="<?= CFG_OPTION ?>[contact_landing_pages][]" multiple size="6" style="width:100%;max-width:520px;padding:6px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;">
                    <?php foreach ( $ct_all_pages as $p ): ?>
                    <option value="<?= (int)$p->ID ?>" <?= in_array( (int)$p->ID, $ct_lp, true ) ? 'selected' : '' ?>><?= esc_html( $p->post_title ) ?> <span style="color:#9ca3af;">(/<?= esc_html( $p->post_name ) ?>)</span></option>
                    <?php endforeach; ?>
                </select>
                <span class="cfg-desc">Hold <kbd>Cmd</kbd>/<kbd>Ctrl</kbd> to select multiple. Visits to these pages are recorded as the session's landing page, so a later contact-form lead is tied to the page the visitor arrived on.</span>
            </div>
            <div class="cfg-field cfg-full">
                <label>Fallback Success Message <span class="cfg-badge">only if no redirect URL</span></label>
                <textarea name="<?= CFG_OPTION ?>[success_msg]"><?= esc_textarea( $s['success_msg'] ) ?></textarea>
            </div>
            <div class="cfg-field">
                <label>Back Link Text</label>
                <input type="text" name="<?= CFG_OPTION ?>[back_link_text]" value="<?= esc_attr( $s['back_link_text'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>Back Link URL</label>
                <input type="text" name="<?= CFG_OPTION ?>[back_link_url]" value="<?= esc_attr( $s['back_link_url'] ) ?>"/>
            </div>
        </div>
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ═══ BOOKING METHOD TAB ═══ -->
    <div id="cfg-bm" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Booking Method</h2>
            <p>Customize the Call vs. Text booking choice page.</p>
        </div>
        <div class="cfg-panel-body">
        <div class="cfg-section-title">Hero Section</div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="bm_show_hero" name="<?= CFG_OPTION ?>[bm_show_hero]" value="1" <?= checked( $s['bm_show_hero'], '1', false ) ?>/>
            <label for="bm_show_hero">Show hero banner on the booking method page</label>
        </div>
        <div class="cfg-grid" style="margin-top:12px;">
            <div class="cfg-field">
                <label>Eyebrow Label</label>
                <input type="text" name="<?= CFG_OPTION ?>[bm_hero_eyebrow]" value="<?= esc_attr( $s['bm_hero_eyebrow'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>H1 Heading</label>
                <input type="text" name="<?= CFG_OPTION ?>[bm_hero_heading]" value="<?= esc_attr( $s['bm_hero_heading'] ) ?>"/>
            </div>
            <div class="cfg-field cfg-full">
                <label>Subheading</label>
                <textarea name="<?= CFG_OPTION ?>[bm_hero_subheading]"><?= esc_textarea( $s['bm_hero_subheading'] ) ?></textarea>
            </div>
            <div class="cfg-field">
                <label>Hero Background Color</label>
                <div class="cfg-color-row">
                    <input type="color" id="c_bm_hero_bg_color" value="<?= esc_attr( $s['bm_hero_bg_color'] ) ?>" oninput="syncColor('bm_hero_bg_color',this.value)"/>
                    <input type="text" id="bm_hero_bg_color" name="<?= CFG_OPTION ?>[bm_hero_bg_color]" value="<?= esc_attr( $s['bm_hero_bg_color'] ) ?>" maxlength="7" oninput="syncPicker('c_bm_hero_bg_color',this.value)"/>
                </div>
            </div>
            <div class="cfg-field">
                <label>Hero Heading Color <span style="font-weight:400;color:#9ca3af;">(leave blank = global text color)</span></label>
                <div class="cfg-color-row">
                    <input type="color" id="c_bm_hero_heading_color" value="<?= esc_attr( $s['bm_hero_heading_color'] ?: '#000000' ) ?>" oninput="syncColor('bm_hero_heading_color',this.value)"/>
                    <input type="text" id="bm_hero_heading_color" name="<?= CFG_OPTION ?>[bm_hero_heading_color]" value="<?= esc_attr( $s['bm_hero_heading_color'] ) ?>" maxlength="7" placeholder="e.g. #1a1a2e" oninput="syncPicker('c_bm_hero_heading_color',this.value)"/>
                </div>
            </div>
            <div class="cfg-field">
                <label>Hero Subtext Color <span style="font-weight:400;color:#9ca3af;">(eyebrow + subtitle — leave blank = global muted color)</span></label>
                <div class="cfg-color-row">
                    <input type="color" id="c_bm_hero_subtext_color" value="<?= esc_attr( $s['bm_hero_subtext_color'] ?: '#6b7280' ) ?>" oninput="syncColor('bm_hero_subtext_color',this.value)"/>
                    <input type="text" id="bm_hero_subtext_color" name="<?= CFG_OPTION ?>[bm_hero_subtext_color]" value="<?= esc_attr( $s['bm_hero_subtext_color'] ) ?>" maxlength="7" placeholder="e.g. #6b7280" oninput="syncPicker('c_bm_hero_subtext_color',this.value)"/>
                </div>
            </div>
        </div>

        <div class="cfg-section-title">Card 1 — Call</div>
        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field">
                    <label>Icon</label>
                    <select name="<?= CFG_OPTION ?>[bm_card1_icon]">
                        <option value="phone"   <?= selected( $s['bm_card1_icon'], 'phone',   false ) ?>>Phone</option>
                        <option value="message" <?= selected( $s['bm_card1_icon'], 'message', false ) ?>>Message / Chat</option>
                        <option value="mail"    <?= selected( $s['bm_card1_icon'], 'mail',    false ) ?>>Email</option>
                        <option value="map"     <?= selected( $s['bm_card1_icon'], 'map',     false ) ?>>Map Pin</option>
                        <option value="clock"   <?= selected( $s['bm_card1_icon'], 'clock',   false ) ?>>Clock</option>
                    </select>
                </div>
                <div class="cfg-field">
                    <label>Eyebrow</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card1_eyebrow]" value="<?= esc_attr( $s['bm_card1_eyebrow'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Heading</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card1_heading]" value="<?= esc_attr( $s['bm_card1_heading'] ) ?>"/>
                </div>
                <div class="cfg-field cfg-full">
                    <label>Body Text</label>
                    <textarea name="<?= CFG_OPTION ?>[bm_card1_body]"><?= esc_textarea( $s['bm_card1_body'] ) ?></textarea>
                </div>
                <div class="cfg-field">
                    <label>Button Text</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card1_btn_text]" value="<?= esc_attr( $s['bm_card1_btn_text'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Button URL / Link</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card1_btn_url]" value="<?= esc_attr( $s['bm_card1_btn_url'] ) ?>" placeholder="tel:+16612594474"/>
                    <span class="cfg-desc">Use <code>tel:+1XXXXXXXXXX</code> for a click-to-call link.</span>
                </div>
            </div>
        </div>

        <div class="cfg-section-title">Card 2 — Text / Online</div>
        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field">
                    <label>Icon</label>
                    <select name="<?= CFG_OPTION ?>[bm_card2_icon]">
                        <option value="message" <?= selected( $s['bm_card2_icon'], 'message', false ) ?>>Message / Chat</option>
                        <option value="phone"   <?= selected( $s['bm_card2_icon'], 'phone',   false ) ?>>Phone</option>
                        <option value="mail"    <?= selected( $s['bm_card2_icon'], 'mail',    false ) ?>>Email</option>
                        <option value="map"     <?= selected( $s['bm_card2_icon'], 'map',     false ) ?>>Map Pin</option>
                        <option value="clock"   <?= selected( $s['bm_card2_icon'], 'clock',   false ) ?>>Clock</option>
                    </select>
                </div>
                <div class="cfg-field">
                    <label>Eyebrow</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card2_eyebrow]" value="<?= esc_attr( $s['bm_card2_eyebrow'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Heading</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card2_heading]" value="<?= esc_attr( $s['bm_card2_heading'] ) ?>"/>
                </div>
                <div class="cfg-field cfg-full">
                    <label>Body Text</label>
                    <textarea name="<?= CFG_OPTION ?>[bm_card2_body]"><?= esc_textarea( $s['bm_card2_body'] ) ?></textarea>
                </div>
                <div class="cfg-field">
                    <label>Button Text</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card2_btn_text]" value="<?= esc_attr( $s['bm_card2_btn_text'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Button URL / Link</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card2_btn_url]" value="<?= esc_attr( $s['bm_card2_btn_url'] ) ?>" placeholder="/contact-form"/>
                </div>
            </div>
        </div>

        <div class="cfg-section-title">Card 3 — Optional Extra Card</div>
        <div class="cfg-card-section">
            <div class="cfg-toggle-row" style="margin-bottom:12px;">
                <input type="checkbox" id="bm_show_card3" name="<?= CFG_OPTION ?>[bm_show_card3]" value="1" <?= checked( $s['bm_show_card3'], '1', false ) ?>/>
                <label for="bm_show_card3"><strong>Enable Card 3</strong> — shows next to the two main cards</label>
            </div>
            <div class="cfg-grid">
                <div class="cfg-field">
                    <label>Icon</label>
                    <select name="<?= CFG_OPTION ?>[bm_card3_icon]">
                        <?php foreach ( [ 'mail'=>'Email', 'phone'=>'Phone', 'message'=>'Message / Chat', 'map'=>'Map Pin', 'clock'=>'Clock' ] as $v => $l ): ?>
                        <option value="<?= $v ?>" <?= selected( $s['bm_card3_icon'], $v, false ) ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cfg-field">
                    <label>Eyebrow</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card3_eyebrow]" value="<?= esc_attr( $s['bm_card3_eyebrow'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Heading</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card3_heading]" value="<?= esc_attr( $s['bm_card3_heading'] ) ?>"/>
                </div>
                <div class="cfg-field cfg-full">
                    <label>Body Text</label>
                    <textarea name="<?= CFG_OPTION ?>[bm_card3_body]"><?= esc_textarea( $s['bm_card3_body'] ) ?></textarea>
                </div>
                <div class="cfg-field">
                    <label>Button Text</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card3_btn_text]" value="<?= esc_attr( $s['bm_card3_btn_text'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Button URL</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card3_btn_url]" value="<?= esc_attr( $s['bm_card3_btn_url'] ) ?>"/>
                </div>
            </div>
        </div>

        <div class="cfg-section-title">Card 4 — Optional Extra Card</div>
        <div class="cfg-card-section">
            <div class="cfg-toggle-row" style="margin-bottom:12px;">
                <input type="checkbox" id="bm_show_card4" name="<?= CFG_OPTION ?>[bm_show_card4]" value="1" <?= checked( $s['bm_show_card4'], '1', false ) ?>/>
                <label for="bm_show_card4"><strong>Enable Card 4</strong> — shows next to the other cards</label>
            </div>
            <div class="cfg-grid">
                <div class="cfg-field">
                    <label>Icon</label>
                    <select name="<?= CFG_OPTION ?>[bm_card4_icon]">
                        <?php foreach ( [ 'map'=>'Map Pin', 'mail'=>'Email', 'phone'=>'Phone', 'message'=>'Message / Chat', 'clock'=>'Clock' ] as $v => $l ): ?>
                        <option value="<?= $v ?>" <?= selected( $s['bm_card4_icon'], $v, false ) ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cfg-field">
                    <label>Eyebrow</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card4_eyebrow]" value="<?= esc_attr( $s['bm_card4_eyebrow'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Heading</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card4_heading]" value="<?= esc_attr( $s['bm_card4_heading'] ) ?>"/>
                </div>
                <div class="cfg-field cfg-full">
                    <label>Body Text</label>
                    <textarea name="<?= CFG_OPTION ?>[bm_card4_body]"><?= esc_textarea( $s['bm_card4_body'] ) ?></textarea>
                </div>
                <div class="cfg-field">
                    <label>Button Text</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card4_btn_text]" value="<?= esc_attr( $s['bm_card4_btn_text'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Button URL</label>
                    <input type="text" name="<?= CFG_OPTION ?>[bm_card4_btn_url]" value="<?= esc_attr( $s['bm_card4_btn_url'] ) ?>"/>
                </div>
            </div>
        </div>

        <div class="cfg-section-title">Bottom CTA Strip</div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="bm_show_cta" name="<?= CFG_OPTION ?>[bm_show_cta]" value="1" <?= checked( $s['bm_show_cta'], '1', false ) ?>/>
            <label for="bm_show_cta">Show CTA section below the cards</label>
        </div>
        <div class="cfg-grid" style="margin-top:12px;">
            <div class="cfg-field">
                <label>CTA Background Color</label>
                <div class="cfg-color-row">
                    <input type="color" id="c_bm_cta_bg_color" value="<?= esc_attr( $s['bm_cta_bg_color'] ) ?>" oninput="syncColor('bm_cta_bg_color',this.value)"/>
                    <input type="text" id="bm_cta_bg_color" name="<?= CFG_OPTION ?>[bm_cta_bg_color]" value="<?= esc_attr( $s['bm_cta_bg_color'] ) ?>" maxlength="7" oninput="syncPicker('c_bm_cta_bg_color',this.value)"/>
                </div>
            </div>
            <div class="cfg-field">
                <label>CTA Heading</label>
                <input type="text" name="<?= CFG_OPTION ?>[bm_cta_heading]" value="<?= esc_attr( $s['bm_cta_heading'] ) ?>"/>
            </div>
            <div class="cfg-field cfg-full">
                <label>CTA Body Paragraph</label>
                <textarea name="<?= CFG_OPTION ?>[bm_cta_body]"><?= esc_textarea( $s['bm_cta_body'] ) ?></textarea>
            </div>
            <div class="cfg-field">
                <label>Button 1 Text</label>
                <input type="text" name="<?= CFG_OPTION ?>[bm_cta_btn1_text]" value="<?= esc_attr( $s['bm_cta_btn1_text'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>Button 1 URL</label>
                <input type="text" name="<?= CFG_OPTION ?>[bm_cta_btn1_url]" value="<?= esc_attr( $s['bm_cta_btn1_url'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>Button 2 Text (ghost / phone)</label>
                <input type="text" name="<?= CFG_OPTION ?>[bm_cta_btn2_text]" value="<?= esc_attr( $s['bm_cta_btn2_text'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>Button 2 URL</label>
                <input type="text" name="<?= CFG_OPTION ?>[bm_cta_btn2_url]" value="<?= esc_attr( $s['bm_cta_btn2_url'] ) ?>"/>
            </div>
        </div>
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ═══ THANK YOU TAB ═══ -->
    <div id="cfg-ty" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Thank You Page</h2>
            <p>Configure the post-submission confirmation page.</p>
        </div>
        <div class="cfg-panel-body">
        <div class="cfg-section-title">Page Background</div>
        <div class="cfg-field" style="max-width:260px;">
            <label>Background Color</label>
            <div class="cfg-color-row">
                <input type="color" id="c_ty_bg_color" value="<?= esc_attr( $s['ty_bg_color'] ) ?>" oninput="syncColor('ty_bg_color',this.value)"/>
                <input type="text" id="ty_bg_color" name="<?= CFG_OPTION ?>[ty_bg_color]" value="<?= esc_attr( $s['ty_bg_color'] ) ?>" maxlength="7" oninput="syncPicker('c_ty_bg_color',this.value)"/>
            </div>
        </div>

        <div class="cfg-section-title">Left Column — Text</div>
        <div class="cfg-grid">
            <div class="cfg-field">
                <label>Eyebrow Label</label>
                <input type="text" name="<?= CFG_OPTION ?>[ty_eyebrow]" value="<?= esc_attr( $s['ty_eyebrow'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>Heading — Line 1</label>
                <input type="text" name="<?= CFG_OPTION ?>[ty_heading_line1]" value="<?= esc_attr( $s['ty_heading_line1'] ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>Heading — Line 2</label>
                <input type="text" name="<?= CFG_OPTION ?>[ty_heading_line2]" value="<?= esc_attr( $s['ty_heading_line2'] ) ?>"/>
            </div>
            <div class="cfg-field cfg-full">
                <label>Body Paragraph</label>
                <textarea name="<?= CFG_OPTION ?>[ty_body]"><?= esc_textarea( $s['ty_body'] ) ?></textarea>
            </div>
        </div>

        <div class="cfg-section-title">Social Link</div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="ty_social_show" name="<?= CFG_OPTION ?>[ty_social_show]" value="1" <?= checked( $s['ty_social_show'], '1', false ) ?>/>
            <label for="ty_social_show">Show social media link</label>
        </div>
        <div class="cfg-grid" style="margin-top:12px;">
            <div class="cfg-field">
                <label>Platform / Icon</label>
                <select name="<?= CFG_OPTION ?>[ty_social_platform]">
                    <?php foreach ( [
                        'instagram' => 'Instagram', 'facebook' => 'Facebook',
                        'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'x' => 'X (Twitter)',
                    ] as $v => $l ): ?>
                    <option value="<?= $v ?>" <?= selected( $s['ty_social_platform'], $v, false ) ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cfg-field">
                <label>Display Label</label>
                <input type="text" name="<?= CFG_OPTION ?>[ty_social_label]" value="<?= esc_attr( $s['ty_social_label'] ) ?>" placeholder="Check out our Instagram"/>
            </div>
            <div class="cfg-field">
                <label>Handle / Username</label>
                <input type="text" name="<?= CFG_OPTION ?>[ty_social_handle]" value="<?= esc_attr( $s['ty_social_handle'] ) ?>" placeholder="@yourpractice"/>
            </div>
            <div class="cfg-field">
                <label>Profile URL</label>
                <input type="url" name="<?= CFG_OPTION ?>[ty_social_url]" value="<?= esc_url( $s['ty_social_url'] ) ?>" placeholder="https://instagram.com/yourpractice"/>
            </div>
        </div>

        <div class="cfg-section-title">Right Column — Image</div>
        <div class="cfg-toggle-row">
            <input type="checkbox" id="ty_show_image" name="<?= CFG_OPTION ?>[ty_show_image]" value="1" <?= checked( $s['ty_show_image'], '1', false ) ?>/>
            <label for="ty_show_image">Show image on the right side</label>
        </div>
        <div class="cfg-grid" style="margin-top:12px;">
            <div class="cfg-field cfg-full">
                <label>Image URL</label>
                <input type="text" name="<?= CFG_OPTION ?>[ty_image_url]" value="<?= esc_url( $s['ty_image_url'] ) ?>" placeholder="https://yoursite.com/wp-content/uploads/smile.jpg"/>
                <span class="cfg-desc">Paste a direct image URL or upload to Media Library and copy the URL.</span>
            </div>
            <div class="cfg-field">
                <label>Image Alt Text</label>
                <input type="text" name="<?= CFG_OPTION ?>[ty_image_alt]" value="<?= esc_attr( $s['ty_image_alt'] ) ?>"/>
            </div>
        </div>
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ═══ ALIGNER FORM TAB ═══ -->
    <div id="cfg-alg" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Aligner Form</h2>
            <p>Configure the multi-step clear aligner estimate quiz.</p>
        </div>
        <div class="cfg-panel-body">
        <p class="cfg-desc">Use shortcode <code>[aligner_form_ghl]</code> on any page. Uses the GHL API key from the GHL + Security tab.</p>

        <div class="cfg-section-title">Global Settings</div>
        <div class="cfg-grid">
            <div class="cfg-field">
                <label>Background Color</label>
                <div style="display:flex;gap:8px;align-items:center;">
                    <input type="color" id="alg_bg_picker" value="<?= esc_attr( $s['alg_bg_color'] ) ?>" oninput="syncColor('alg_bg_text',this.value)"/>
                    <input type="text" id="alg_bg_text" name="<?= CFG_OPTION ?>[alg_bg_color]" value="<?= esc_attr( $s['alg_bg_color'] ) ?>" oninput="syncPicker('alg_bg_picker',this.value)" style="width:110px;"/>
                </div>
                <span class="cfg-desc">Page & card background color (default white #ffffff)</span>
            </div>
            <div class="cfg-field">
                <label>Accent / Highlight Color</label>
                <div style="display:flex;gap:8px;align-items:center;">
                    <input type="color" id="alg_accent_picker" value="<?= esc_attr( $s['alg_accent_color'] ) ?>" oninput="syncColor('alg_accent_text',this.value)"/>
                    <input type="text" id="alg_accent_text" name="<?= CFG_OPTION ?>[alg_accent_color]" value="<?= esc_attr( $s['alg_accent_color'] ) ?>" oninput="syncPicker('alg_accent_picker',this.value)" style="width:110px;"/>
                </div>
                <span class="cfg-desc">Heading & button color (default gold #C9A84C)</span>
            </div>
            <div class="cfg-field">
                <label>Success Redirect URL</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_success_url]" value="<?= esc_attr( $s['alg_success_url'] ?? '' ) ?>" placeholder="/thank-you"/>
                <span class="cfg-desc">Where to go after form submit. Leave blank to show inline thank-you.</span>
            </div>
            <div class="cfg-field">
                <label>Hide Page Header</label>
                <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="hidden" name="<?= CFG_OPTION ?>[alg_hide_page_header]" value="0"/>
                    <input type="checkbox" name="<?= CFG_OPTION ?>[alg_hide_page_header]" value="1" <?= ! empty( $s['alg_hide_page_header'] ) ? 'checked' : '' ?>/>
                    <span>Hide the theme <code>&lt;header&gt;</code> on pages using this form</span>
                </label>
                <span class="cfg-desc">Hides the site navigation header for a full-page embed.</span>
            </div>
            <div class="cfg-field">
                <label>Page Top Padding (rem)</label>
                <input type="number" step="0.5" name="<?= CFG_OPTION ?>[alg_page_top_padding]" value="<?= esc_attr( $s['alg_page_top_padding'] ?? '3' ) ?>" placeholder="3" style="width:100px;"/>
                <span class="cfg-desc">Space above the form content (below the progress bar).</span>
            </div>
            <div class="cfg-field">
                <label>Page Bottom Padding (rem)</label>
                <input type="number" step="0.5" name="<?= CFG_OPTION ?>[alg_page_bottom_padding]" value="<?= esc_attr( $s['alg_page_bottom_padding'] ?? '3' ) ?>" placeholder="3" style="width:100px;"/>
            </div>
            <div class="cfg-field cfg-full">
                <label>Landing Pages <span style="font-weight:400;color:#9ca3af;">— marketing pages that lead to this form</span></label>
                <?php
                $alg_lp = (array)( $s['alg_landing_pages'] ?? [] );
                $alg_lp = array_map( 'intval', $alg_lp );
                $alg_all_pages = get_pages( [ 'sort_column' => 'post_title', 'sort_order' => 'ASC' ] );
                ?>
                <select name="<?= CFG_OPTION ?>[alg_landing_pages][]" multiple size="6" style="width:100%;max-width:520px;padding:6px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;">
                    <?php foreach ( $alg_all_pages as $p ): ?>
                    <option value="<?= (int)$p->ID ?>" <?= in_array( (int)$p->ID, $alg_lp, true ) ? 'selected' : '' ?>><?= esc_html( $p->post_title ) ?> <span style="color:#9ca3af;">(/<?= esc_html( $p->post_name ) ?>)</span></option>
                    <?php endforeach; ?>
                </select>
                <span class="cfg-desc">Hold <kbd>Cmd</kbd>/<kbd>Ctrl</kbd> to select multiple. Visitors who land on these pages will be tracked as part of the aligner journey funnel in Analytics.</span>
            </div>
            <div class="cfg-field cfg-full">
                <label>Analytics Funnel Labels <span style="font-weight:400;color:#9ca3af;">— what each funnel row says in the Aligner tab</span></label>
                <div style="display:grid;grid-template-columns:140px 1fr;gap:8px 10px;align-items:center;max-width:680px;">
                    <span style="font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Landing row</span>
                    <input type="text" name="<?= CFG_OPTION ?>[alg_an_lbl_landing]" value="<?= esc_attr( $s['alg_an_lbl_landing'] ?? '' ) ?>" placeholder="Marketing page visit (came from landing page)"/>
                    <span style="font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Page-loaded row</span>
                    <input type="text" name="<?= CFG_OPTION ?>[alg_an_lbl_view]" value="<?= esc_attr( $s['alg_an_lbl_view'] ?? '' ) ?>" placeholder="Visitor reached the aligner quiz page"/>
                    <span style="font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Submitted row</span>
                    <input type="text" name="<?= CFG_OPTION ?>[alg_an_lbl_complete]" value="<?= esc_attr( $s['alg_an_lbl_complete'] ?? '' ) ?>" placeholder="Submitted form (became a lead)"/>
                </div>
                <span class="cfg-desc">Rename the meta funnel rows shown at the top/bottom of the Aligner Quiz analytics tab. The individual question rows in the funnel are derived from your question editor below and update automatically.</span>
            </div>
        </div>

        <div class="cfg-section-title" style="margin-top:24px;">New Lead Capture Ending <span style="font-weight:400;color:#9ca3af;font-size:12px;">— only shown on pages using <code>[aligner_form_ghl ending="v2"]</code></span></div>
        <p class="cfg-desc">Replaces the Limited Time Offer + Contact steps with: results preview → first name → mobile number → confirmation. Questions, colours and the clinic phone come from the settings above.</p>
        <div class="cfg-grid">
            <div class="cfg-field cfg-full">
                <label>Case type &amp; treatment time by alignment answer</label>
                <textarea name="<?= CFG_OPTION ?>[alg_v2_case_map]" rows="5" style="font-family:monospace;font-size:12px;"><?= esc_textarea( $s['alg_v2_case_map'] ?? '' ) ?></textarea>
                <span class="cfg-desc">One per line: <code>Alignment answer | Case type | Treatment time</code>. Shown on the results screen.</span>
            </div>
            <div class="cfg-field">
                <label>When a bite issue is picked (and the case above is Mild)</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_v2_bite_case]" value="<?= esc_attr( $s['alg_v2_bite_case'] ?? '' ) ?>" placeholder="Moderate | 9–14 months"/>
            </div>
            <div class="cfg-field cfg-full">
                <label>"Included with your estimate" list (first-name screen)</label>
                <textarea name="<?= CFG_OPTION ?>[alg_v2_included]" rows="3"><?= esc_textarea( $s['alg_v2_included'] ?? '' ) ?></textarea>
            </div>
            <div class="cfg-field cfg-full">
                <label>Note under the "Text Me My Estimate" button</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_v2_phone_note]" value="<?= esc_attr( $s['alg_v2_phone_note'] ?? '' ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>Doctors (trust card on the phone screen)</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_v2_doctors]" value="<?= esc_attr( $s['alg_v2_doctors'] ?? '' ) ?>" placeholder="Dr. Jane Smith &amp; Dr. John Doe"/>
            </div>
            <div class="cfg-field">
                <label>Doctor photos (trust card)</label>
                <textarea name="<?= CFG_OPTION ?>[alg_v2_doctor_photos]" rows="2" style="font-family:monospace;font-size:12px;"><?= esc_textarea( $s['alg_v2_doctor_photos'] ?? '' ) ?></textarea>
                <span class="cfg-desc">One image URL per line, in the same order as the doctors. A doctor without a photo shows initials.</span>
            </div>
            <div class="cfg-field">
                <label>Address line (trust card)</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_v2_address]" value="<?= esc_attr( $s['alg_v2_address'] ?? '' ) ?>" placeholder="123 Main St, City · Free parking"/>
            </div>
            <div class="cfg-field">
                <label>Extra trust line (trust card)</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_v2_trust]" value="<?= esc_attr( $s['alg_v2_trust'] ?? '' ) ?>"/>
            </div>
            <div class="cfg-field">
                <label>SMS number the estimate is texted from</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_v2_sms_number]" value="<?= esc_attr( $s['alg_v2_sms_number'] ?? '' ) ?>" placeholder="(555) 555-5555"/>
                <span class="cfg-desc">Shown on the confirmation screen. Leave empty to hide.</span>
            </div>
            <div class="cfg-field cfg-full">
                <label>Before &amp; after cases (confirmation screen)</label>
                <textarea name="<?= CFG_OPTION ?>[alg_v2_cases]" rows="3" style="font-family:monospace;font-size:12px;"><?= esc_textarea( $s['alg_v2_cases'] ?? '' ) ?></textarea>
                <span class="cfg-desc">One per line: <code>Before image URL | After image URL | Caption</code> (up to 2 are shown).</span>
            </div>
            <div class="cfg-field">
                <label>"See all before &amp; afters" link</label>
                <input type="text" name="<?= CFG_OPTION ?>[alg_v2_gallery_url]" value="<?= esc_attr( $s['alg_v2_gallery_url'] ?? '' ) ?>" placeholder="/before-after/"/>
            </div>
        </div>

        <div class="cfg-section-title" style="margin-top:24px;">Form Steps</div>
        <p class="cfg-desc">Click a step to expand and edit. Use ↑↓ to reorder. Steps auto-advance on selection for yes/no and image types.</p>

        <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:12px 14px;margin:12px 0;font-size:12.5px;color:#1e40af;">
            <strong>Standard order:</strong> Intro → Have you had orthodontic treatment before? → Crowns/bridges/implants/veneers? → How would you describe your teeth alignment? → Bite issues? → Dental insurance? → Limited Time Offer → Contact Form. If your saved order has drifted, click <em>Restore Standard Order</em> below to snap back. Any extra custom questions you've added are preserved and placed just before the Limited Time Offer step.
        </div>

        <div id="alg-builder" style="margin-top:12px;"></div>

        <div style="display:flex;gap:10px;margin-top:16px;align-items:center;flex-wrap:wrap;">
            <select id="alg-add-type" style="padding:7px 12px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;">
                <option value="yesno">Yes / No Question</option>
                <option value="image">Image Choice Question</option>
                <option value="intro">Intro Screen</option>
                <option value="content">Content / Offer Screen</option>
                <option value="contact">Contact Form</option>
            </select>
            <button type="button" id="alg-add-step-btn" class="button">+ Add Step</button>
            <button type="button" id="alg-restore-order-btn" class="button" style="margin-left:auto;">↻ Restore Standard Order</button>
            <span id="alg-restore-order-status" style="font-size:12px;color:#6b7280;"></span>
            <button type="button" onclick="algResetSteps()" class="button" style="color:#b32d2e;">↺ Reset to Defaults</button>
        </div>
        <script>
        (function(){
            var btn = document.getElementById('alg-restore-order-btn');
            if (!btn) return;
            btn.addEventListener('click', function(){
                if (!confirm('This will reorder your saved aligner steps to match the standard company template. Any customizations of the standard questions are preserved. Continue?')) return;
                var status = document.getElementById('alg-restore-order-status');
                btn.disabled = true;
                status.textContent = 'Restoring…'; status.style.color = '#6b7280';
                fetch('<?= admin_url("admin-ajax.php") ?>', {
                    method: 'POST',
                    headers: {'Content-Type':'application/x-www-form-urlencoded'},
                    body: 'action=cfg_aligner_restore_order&nonce=<?= wp_create_nonce("cfg_fields_nonce") ?>'
                })
                .then(function(r){ return r.json(); })
                .then(function(res){
                    btn.disabled = false;
                    status.textContent = res.success ? '✓ ' + res.data + ' Reload the page to see the changes.' : '✗ ' + (res.data || 'Error');
                    status.style.color = res.success ? '#16a34a' : '#dc2626';
                })
                .catch(function(){ btn.disabled = false; status.textContent='✗ Request failed'; status.style.color='#dc2626'; });
            });
        })();
        </script>

        <textarea name="cfg_aligner_steps" id="cfg_aligner_steps_json" style="display:none;"></textarea>

        <template id="alg-step-tpl">
            <div class="alg-admin-step" style="border:1px solid #c3c4c7;border-radius:6px;margin-bottom:10px;background:#fff;">
                <div class="alg-step-hdr" style="display:flex;align-items:center;gap:8px;padding:10px 14px;cursor:pointer;user-select:none;background:#f9f9f9;border-radius:6px 6px 0 0;">
                    <span class="alg-step-num" style="background:#2271b1;color:#fff;border-radius:50%;width:22px;height:22px;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;"></span>
                    <span class="alg-step-type-badge" style="background:#e8f4fd;color:#2271b1;font-size:10px;padding:2px 7px;border-radius:3px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;flex-shrink:0;"></span>
                    <span class="alg-step-preview" style="color:#3c434a;font-size:12px;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
                    <div style="display:flex;gap:3px;flex-shrink:0;">
                        <button type="button" class="alg-move-up button button-small" title="Move up" style="padding:2px 7px;">↑</button>
                        <button type="button" class="alg-move-down button button-small" title="Move down" style="padding:2px 7px;">↓</button>
                        <button type="button" class="alg-delete button button-small" title="Delete" style="padding:2px 7px;color:#b32d2e;">✕</button>
                    </div>
                    <span class="alg-toggle-icon" style="font-size:9px;color:#888;margin-left:4px;">▼</span>
                </div>
                <div class="alg-step-body" style="display:none;padding:16px 18px;border-top:1px solid #e5e5e5;">
                    <div style="margin-bottom:14px;">
                        <label style="font-weight:600;font-size:13px;display:block;margin-bottom:5px;">Step Type</label>
                        <select class="alg-f-type" style="padding:6px 10px;border:1px solid #8c8f94;border-radius:4px;min-width:200px;">
                            <option value="intro">Intro Screen</option>
                            <option value="yesno">Yes / No Question</option>
                            <option value="image">Image Choice Question</option>
                            <option value="content">Content / Offer Screen</option>
                            <option value="contact">Contact Form</option>
                        </select>
                    </div>
                    <div class="alg-fields-intro">
                        <div class="cfg-grid">
                            <div class="cfg-field"><label>Title</label><input type="text" class="alg-f-title" style="width:100%;"/></div>
                            <div class="cfg-field"><label>Button Text</label><input type="text" class="alg-f-btn-text" style="width:100%;"/></div>
                            <div class="cfg-field cfg-full"><label>Subtitle / Description</label><textarea class="alg-f-subtitle" rows="2" style="width:100%;"></textarea></div>
                            <div class="cfg-field cfg-full"><label>Bullet Points <span style="font-weight:400;color:#666;">(one per line)</span></label><textarea class="alg-f-bullets" rows="3" style="width:100%;"></textarea></div>
                            <div class="cfg-field cfg-full" style="margin-top:6px;padding:10px 12px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:6px;">
                                <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                                    <input type="checkbox" class="alg-f-intro-trust-show" style="margin:0;"/> Show trust strip
                                </label>
                                <p style="margin:0 0 6px;font-size:11px;color:#6b7280;">Off by default. A small line under the bullets, e.g. <em>★ 5.0 · 90+ Google reviews · Your Practice Name</em>.</p>
                                <input type="text" class="alg-f-intro-trust-text" placeholder="★ 5.0 · 90+ Google reviews · Your Practice, City" style="width:100%;"/>
                            </div>
                            <div class="cfg-field cfg-full" style="margin-top:4px;padding:10px 12px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:6px;">
                                <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                                    <input type="checkbox" class="alg-f-intro-micro-show" style="margin:0;"/> Show microcopy under the CTA
                                </label>
                                <p style="margin:0 0 6px;font-size:11px;color:#6b7280;">Off by default. Reassurance line directly under the button, e.g. <em>No payment info required. No commitment. Just clarity.</em></p>
                                <input type="text" class="alg-f-intro-micro-text" placeholder="No payment info required. No commitment. Just clarity." style="width:100%;"/>
                            </div>
                        </div>
                    </div>
                    <div class="alg-fields-yesno">
                        <div class="cfg-grid">
                            <div class="cfg-field cfg-full"><label>Question</label><input type="text" class="alg-f-question" style="width:100%;"/></div>
                            <div class="cfg-field"><label>Hint / Subtext</label><input type="text" class="alg-f-hint" style="width:100%;"/></div>
                            <div class="cfg-field"><label>Field Key <span style="font-weight:400;color:#666;">(sent to GHL)</span></label><input type="text" class="alg-f-key" placeholder="e.g. prev_orthodontic" style="width:100%;"/></div>
                        </div>
                    </div>
                    <div class="alg-fields-image">
                        <div class="cfg-grid">
                            <div class="cfg-field cfg-full"><label>Question</label><input type="text" class="alg-f-question" style="width:100%;"/></div>
                            <div class="cfg-field"><label>Hint / Subtext</label><input type="text" class="alg-f-hint" style="width:100%;"/></div>
                            <div class="cfg-field"><label>Field Key</label><input type="text" class="alg-f-key" placeholder="e.g. teeth_alignment" style="width:100%;"/></div>
                        </div>
                        <div style="margin-top:14px;">
                            <label style="font-weight:600;font-size:13px;display:block;margin-bottom:4px;">Choices</label>
                            <div style="display:grid;grid-template-columns:2fr 52px auto 28px;gap:4px;margin-bottom:6px;padding:0 2px;">
                                <span style="font-size:11px;color:#666;">Label</span>
                                <span style="font-size:11px;color:#666;">Emoji</span>
                                <span style="font-size:11px;color:#666;">Image (optional)</span>
                                <span></span>
                            </div>
                            <div class="alg-choices-container" style="display:flex;flex-direction:column;gap:6px;"></div>
                            <button type="button" class="alg-add-choice button button-small" style="margin-top:8px;">+ Add Choice</button>
                        </div>
                    </div>
                    <div class="alg-fields-content">
                        <div class="cfg-grid">
                            <div class="cfg-field"><label>Title</label><input type="text" class="alg-f-title" style="width:100%;"/></div>
                            <div class="cfg-field"><label>Button Text</label><input type="text" class="alg-f-btn-text" style="width:100%;"/></div>
                            <div class="cfg-field cfg-full"><label>Subtitle</label><input type="text" class="alg-f-subtitle" style="width:100%;"/></div>
                            <div class="cfg-field cfg-full"><label>Bullet Points <span style="font-weight:400;color:#666;">(one per line)</span></label><textarea class="alg-f-bullets" rows="3" style="width:100%;"></textarea></div>
                        </div>
                    </div>
                    <div class="alg-fields-contact">
                        <div class="cfg-grid">
                            <div class="cfg-field"><label>Title</label><input type="text" class="alg-f-title" style="width:100%;"/></div>
                            <div class="cfg-field"><label>Button Text</label><input type="text" class="alg-f-btn-text" style="width:100%;"/></div>
                            <div class="cfg-field cfg-full"><label>Subtitle</label><textarea class="alg-f-subtitle" rows="2" style="width:100%;"></textarea></div>
                            <div class="cfg-field cfg-full" style="margin-top:6px;padding:10px 12px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:6px;">
                                <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                                    <input type="checkbox" class="alg-f-contact-consent-show" style="margin:0;"/> Show consent / privacy line
                                </label>
                                <p style="margin:0 0 6px;font-size:11px;color:#6b7280;">Off by default. Compliance microcopy under the form (CASL / GDPR). Plain text — line breaks become real line breaks.</p>
                                <textarea class="alg-f-contact-consent-text" rows="3" placeholder="🔒 Your information is private and never sold. By continuing, you agree to receive your estimate and related messages by text and email. Reply STOP anytime." style="width:100%;"></textarea>
                            </div>
                            <div class="cfg-field cfg-full" style="margin-top:4px;padding:10px 12px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:6px;">
                                <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                                    <input type="checkbox" class="alg-f-contact-trust-show" style="margin:0;"/> Show trust strip under the form
                                </label>
                                <p style="margin:0 0 6px;font-size:11px;color:#6b7280;">Off by default. One line + optional quote, e.g. <em>★ 5.0 · 90+ Google reviews</em> with a short testimonial.</p>
                                <input type="text" class="alg-f-contact-trust-text" placeholder="★ 5.0 · 90+ Google reviews" style="width:100%;margin-bottom:6px;"/>
                                <input type="text" class="alg-f-contact-trust-quote" placeholder="&quot;Honest explanations without pressure.&quot; — The Mill Street team" style="width:100%;"/>
                            </div>
                        </div>
                        <p class="cfg-desc" style="margin-top:8px;">Contact form always collects: First Name, Last Name, Phone, Email. All quiz answers are sent to GHL as custom fields and tags.</p>
                    </div>
                </div>
            </div>
        </template>

        <script>
        (function(){
            var savedData = <?= wp_json_encode( cfg_aligner_get() ) ?>;
            var dflts     = <?= wp_json_encode( cfg_aligner_defaults() ) ?>;
            var builder   = document.getElementById('alg-builder');
            var tpl       = document.getElementById('alg-step-tpl');
            var LABELS    = {intro:'Intro Screen',yesno:'Yes/No Question',image:'Image Choices',content:'Content Screen',contact:'Contact Form'};

            function init(data) {
                builder.innerHTML = '';
                data.forEach(function(step){ builder.appendChild(mkCard(step)); });
                renumber();
            }

            function mkCard(step) {
                var frag = tpl.content.cloneNode(true);
                var card = frag.querySelector('.alg-admin-step');
                var type = step.type || 'yesno';

                var ts = card.querySelector('.alg-f-type');
                ts.value = type;
                applyType(card, type);
                ts.addEventListener('change', function(){ applyType(card, this.value); refreshPreview(card); });

                function sf(sel, val) {
                    if (val === undefined || val === null) return;
                    card.querySelectorAll(sel).forEach(function(el){
                        if (el.type === 'checkbox') el.checked = val === '1' || val === true || val === 1;
                        else el.value = val;
                    });
                }
                sf('.alg-f-title',    step.title    || step.question || '');
                sf('.alg-f-subtitle', step.type === 'yesno' || step.type === 'image' ? (step.hint || '') : (step.subtitle || ''));
                sf('.alg-f-bullets',  step.bullets  || '');
                sf('.alg-f-btn-text', step.btn_text || '');
                sf('.alg-f-question', step.question || '');
                sf('.alg-f-hint',     step.hint     || '');
                sf('.alg-f-key',      step.field_key|| '');
                // New optional toggle-controlled blocks (intro + contact only)
                sf('.alg-f-intro-trust-show',    step.trust_show    || '');
                sf('.alg-f-intro-trust-text',    step.trust_text    || '');
                sf('.alg-f-intro-micro-show',    step.micro_show    || '');
                sf('.alg-f-intro-micro-text',    step.micro_text    || '');
                sf('.alg-f-contact-trust-show',  step.trust_show    || '');
                sf('.alg-f-contact-trust-text',  step.trust_text    || '');
                sf('.alg-f-contact-trust-quote', step.trust_quote   || '');
                sf('.alg-f-contact-consent-show',step.consent_show  || '');
                sf('.alg-f-contact-consent-text',step.consent_text  || '');

                if (type === 'image' && step.choices) {
                    var cc = card.querySelector('.alg-choices-container');
                    step.choices.forEach(function(c){ cc.appendChild(mkChoice(c.label||'',c.emoji||'',c.img||'')); });
                }

                refreshPreview(card);
                card.querySelectorAll('input,textarea').forEach(function(el){ el.addEventListener('input', function(){ refreshPreview(card); }); });

                card.querySelector('.alg-step-hdr').addEventListener('click', function(e){
                    if (e.target.closest('button') || e.target.tagName === 'SELECT') return;
                    var body = card.querySelector('.alg-step-body');
                    var icon = card.querySelector('.alg-toggle-icon');
                    var open = body.style.display !== 'none';
                    body.style.display = open ? 'none' : 'block';
                    icon.textContent = open ? '▼' : '▲';
                    card.querySelector('.alg-step-hdr').style.borderRadius = open ? '6px 6px 0 0' : '6px';
                });
                card.querySelector('.alg-delete').addEventListener('click', function(){
                    if (confirm('Delete this step?')) { card.remove(); renumber(); }
                });
                card.querySelector('.alg-move-up').addEventListener('click', function(e){
                    e.stopPropagation();
                    var prev = card.previousElementSibling;
                    if (prev) { builder.insertBefore(card, prev); renumber(); }
                });
                card.querySelector('.alg-move-down').addEventListener('click', function(e){
                    e.stopPropagation();
                    var next = card.nextElementSibling;
                    if (next) { builder.insertBefore(next, card); renumber(); }
                });
                var addChoiceBtn = card.querySelector('.alg-add-choice');
                if (addChoiceBtn) {
                    addChoiceBtn.addEventListener('click', function(){
                        card.querySelector('.alg-choices-container').appendChild(mkChoice('New Option','🦷',''));
                    });
                }
                return card;
            }

            function applyType(card, type) {
                ['intro','yesno','image','content','contact'].forEach(function(t){
                    var el = card.querySelector('.alg-fields-' + t);
                    if (el) el.style.display = t === type ? 'block' : 'none';
                });
                var badge = card.querySelector('.alg-step-type-badge');
                if (badge) badge.textContent = LABELS[type] || type;
            }

            function refreshPreview(card) {
                var type = card.querySelector('.alg-f-type').value;
                var txt = '';
                if (type === 'yesno' || type === 'image') {
                    var el = card.querySelector('.alg-f-question'); txt = el ? el.value : '';
                } else {
                    var el = card.querySelector('.alg-f-title'); txt = el ? el.value : '';
                }
                var prev = card.querySelector('.alg-step-preview');
                if (prev) prev.textContent = txt ? '— ' + txt : '';
            }

            function renumber() {
                Array.from(builder.querySelectorAll('.alg-admin-step')).forEach(function(c,i){
                    var n = c.querySelector('.alg-step-num'); if (n) n.textContent = i + 1;
                });
            }

            window.algChooseImg = function(btn) {
                var wrapper = btn.closest('.alg-img-cell');
                var urlInput = wrapper.querySelector('input.alg-img-url');
                var frame = wp.media({ title: 'Choose Image', button: { text: 'Use this image' }, multiple: false });
                frame.on('select', function() {
                    var att = frame.state().get('selection').first().toJSON();
                    urlInput.value = att.url;
                    var prev = wrapper.querySelector('.alg-img-prev');
                    prev.innerHTML = '<img src="'+att.url+'" style="width:36px;height:36px;object-fit:cover;border-radius:3px;border:1px solid #ddd;">';
                });
                frame.open();
            };
            window.algRemoveImg = function(btn) {
                var wrapper = btn.closest('.alg-img-cell');
                wrapper.querySelector('input.alg-img-url').value = '';
                wrapper.querySelector('.alg-img-prev').innerHTML = '<span style="width:36px;height:36px;background:#f0f0f1;border-radius:3px;border:1px solid #ddd;display:flex;align-items:center;justify-content:center;font-size:16px;color:#bbb;">+</span>';
            };

            function mkChoice(label, emoji, img) {
                var div = document.createElement('div');
                div.style.cssText = 'display:grid;grid-template-columns:2fr 52px auto 28px;gap:4px;align-items:center;';
                var hq = function(s){ return String(s||'').replace(/&/g,'&amp;').replace(/"/g,'&quot;'); };
                var prevHtml = img
                    ? '<img src="'+hq(img)+'" style="width:36px;height:36px;object-fit:cover;border-radius:3px;border:1px solid #ddd;">'
                    : '<span style="width:36px;height:36px;background:#f0f0f1;border-radius:3px;border:1px solid #ddd;display:flex;align-items:center;justify-content:center;font-size:16px;color:#bbb;">+</span>';
                div.innerHTML =
                    '<input type="text" placeholder="Label" value="'+hq(label)+'" style="padding:5px 8px;border:1px solid #8c8f94;border-radius:3px;font-size:13px;width:100%;"/>' +
                    '<input type="text" placeholder="😬" value="'+hq(emoji)+'" style="padding:5px 4px;border:1px solid #8c8f94;border-radius:3px;font-size:1.15rem;text-align:center;width:100%;"/>' +
                    '<div class="alg-img-cell" style="display:flex;align-items:center;gap:4px;">' +
                      '<div class="alg-img-prev" style="flex-shrink:0;">'+prevHtml+'</div>' +
                      '<button type="button" class="button" style="font-size:11px;padding:2px 6px;height:auto;white-space:nowrap;" onclick="algChooseImg(this)">Choose Image</button>' +
                      '<button type="button" title="Remove image" onclick="algRemoveImg(this)" style="background:none;border:none;cursor:pointer;color:#999;font-size:11px;padding:0;line-height:1;">✕</button>' +
                      '<input type="hidden" class="alg-img-url" value="'+hq(img)+'"/>' +
                    '</div>' +
                    '<button type="button" title="Remove choice" onclick="this.closest(\'div\').remove()" style="background:none;border:none;cursor:pointer;color:#b32d2e;font-size:1rem;padding:0;line-height:1;">✕</button>';
                return div;
            }

            document.getElementById('alg-add-step-btn').addEventListener('click', function(){
                var type = document.getElementById('alg-add-type').value;
                var now  = Date.now();
                var map  = {
                    intro:   {type:'intro',   title:'New Intro',        subtitle:'', bullets:'', btn_text:'Get Started'},
                    yesno:   {type:'yesno',   question:'New question?', hint:'', field_key:'q_'+now},
                    image:   {type:'image',   question:'New question?', hint:'', field_key:'q_'+now, choices:[{label:'Option A',emoji:'🦷',img:''},{label:'Option B',emoji:'🦷',img:''}]},
                    content: {type:'content', title:'New Offer',        subtitle:'', bullets:'', btn_text:'Continue'},
                    contact: {type:'contact', title:'Get Your Estimate',subtitle:'', btn_text:'Submit'},
                };
                var card = mkCard(map[type] || map.yesno);
                card.querySelector('.alg-step-body').style.display = 'block';
                card.querySelector('.alg-toggle-icon').textContent = '▲';
                builder.appendChild(card);
                renumber();
                card.scrollIntoView({behavior:'smooth',block:'nearest'});
            });

            window.algResetSteps = function(){
                if (confirm('Reset all steps to defaults? Save after resetting.')) { init(dflts); }
            };

            document.querySelector('form[action="options.php"]').addEventListener('submit', function(){
                var steps = [];
                builder.querySelectorAll('.alg-admin-step').forEach(function(card){
                    var type = card.querySelector('.alg-f-type').value;
                    var step = {type:type};
                    function gf(sel){ var el = card.querySelector(sel); return el ? el.value : ''; }
                    function gc(sel){ var el = card.querySelector(sel); return el && el.checked ? '1' : '0'; }
                    if (type === 'intro' || type === 'content') {
                        step.title    = gf('.alg-f-title');
                        step.subtitle = gf('.alg-f-subtitle');
                        step.bullets  = gf('.alg-f-bullets');
                        step.btn_text = gf('.alg-f-btn-text');
                        if (type === 'intro') {
                            step.trust_show = gc('.alg-f-intro-trust-show');
                            step.trust_text = gf('.alg-f-intro-trust-text');
                            step.micro_show = gc('.alg-f-intro-micro-show');
                            step.micro_text = gf('.alg-f-intro-micro-text');
                        }
                    } else if (type === 'yesno') {
                        step.question  = gf('.alg-f-question');
                        step.hint      = gf('.alg-f-hint');
                        step.field_key = gf('.alg-f-key');
                    } else if (type === 'image') {
                        step.question  = gf('.alg-f-question');
                        step.hint      = gf('.alg-f-hint');
                        step.field_key = gf('.alg-f-key');
                        step.choices   = [];
                        card.querySelectorAll('.alg-choices-container > div').forEach(function(row){
                            var texts = row.querySelectorAll('input[type=text]');
                            var imgEl = row.querySelector('input.alg-img-url');
                            step.choices.push({label:texts[0]?texts[0].value:'', emoji:texts[1]?texts[1].value:'', img:imgEl?imgEl.value:''});
                        });
                    } else if (type === 'contact') {
                        step.title    = gf('.alg-f-title');
                        step.subtitle = gf('.alg-f-subtitle');
                        step.btn_text = gf('.alg-f-btn-text');
                        step.trust_show  = gc('.alg-f-contact-trust-show');
                        step.trust_text  = gf('.alg-f-contact-trust-text');
                        step.trust_quote = gf('.alg-f-contact-trust-quote');
                        step.consent_show = gc('.alg-f-contact-consent-show');
                        step.consent_text = gf('.alg-f-contact-consent-text');
                    }
                    steps.push(step);
                });
                document.getElementById('cfg_aligner_steps_json').value = JSON.stringify(steps);
            });

            init(savedData);
        })();
        </script>
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ═══ IMPLANT ESTIMATOR TAB ═══ -->
    <div id="cfg-imp" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Implant Estimator</h2>
            <p>Configure the dental implant cost estimator sidebar and quiz.</p>
        </div>
    <style>
    /* ── IMP REDESIGN ─────────────────────────────────── */
    .imp-sw-row{display:flex;align-items:center;justify-content:space-between;padding:13px 16px;border-radius:8px;background:#fff;border:1px solid #e5e7eb;margin-bottom:8px;transition:box-shadow .15s;}
    .imp-sw-row:hover{box-shadow:0 1px 4px rgba(0,0,0,.08);}
    .imp-sw-info{flex:1;min-width:0;padding-right:16px;}
    .imp-sw-info strong{font-size:13px;color:#1d2327;display:block;margin-bottom:2px;}
    .imp-sw-info span{font-size:12px;color:#6b7280;line-height:1.4;}
    .imp-sw{position:relative;display:inline-block;width:42px;height:24px;flex-shrink:0;}
    .imp-sw input{opacity:0;width:0;height:0;position:absolute;}
    .imp-sw-slider{position:absolute;inset:0;background:#c7ccd1;border-radius:24px;cursor:pointer;transition:background .2s;}
    .imp-sw-slider:before{content:'';position:absolute;width:18px;height:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,.2);}
    .imp-sw input:checked + .imp-sw-slider{background:#2271b1;}
    .imp-sw input:checked + .imp-sw-slider:before{transform:translateX(18px);}
    .imp-sw input:focus + .imp-sw-slider{outline:2px solid #2271b1;outline-offset:2px;}
    .imp-section-hdr{display:flex;align-items:center;gap:10px;padding:14px 0 10px;border-bottom:2px solid #f0f0f1;margin-bottom:16px;}
    .imp-section-hdr .imp-section-icon{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0;}
    .imp-section-hdr h3{margin:0;font-size:14px;font-weight:700;color:#1d2327;}
    .imp-section-hdr p{margin:2px 0 0;font-size:12px;color:#6b7280;}
    .imp-pricing-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;}
    .imp-price-card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:14px 16px;position:relative;}
    .imp-price-card.disabled-card{opacity:.4;pointer-events:none;}
    .imp-price-card-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:10px;display:flex;align-items:center;gap:6px;}
    .imp-price-card-label span.dot{width:8px;height:8px;border-radius:50%;display:inline-block;}
    .imp-price-range-row{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
    .imp-price-range-row .cfg-field label{font-size:11px;color:#9ca3af;font-weight:600;text-transform:uppercase;letter-spacing:.04em;}
    .imp-path-accordion{border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;margin-bottom:10px;}
    .imp-path-header{display:flex;align-items:center;gap:12px;padding:13px 16px;cursor:pointer;user-select:none;background:#fafafa;transition:background .15s;}
    .imp-path-header:hover{background:#f3f4f6;}
    .imp-path-header .imp-path-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0;}
    .imp-path-header .imp-path-title{flex:1;font-size:13px;font-weight:700;color:#1d2327;}
    .imp-path-header .imp-path-count{font-size:11px;color:#9ca3af;background:#f0f0f1;padding:2px 8px;border-radius:12px;}
    .imp-path-header .imp-path-chevron{font-size:12px;color:#9ca3af;transition:transform .2s;margin-left:4px;}
    .imp-path-header.open .imp-path-chevron{transform:rotate(180deg);}
    .imp-path-body{display:none;padding:16px;background:#fff;border-top:1px solid #e5e7eb;}
    .imp-path-body.open{display:block;}
    .imp-path-body .cfg-grid{gap:12px 20px;}
    .imp-q-label{font-size:11px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;}
    .imp-result-suffix-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;}
    .imp-q-block{background:#fafafa;border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;margin-bottom:10px;}
    .imp-q-title-input{width:100%;padding:7px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;margin-bottom:10px;box-sizing:border-box;}
    .imp-opts-grid{display:flex;flex-direction:column;gap:6px;}
    .imp-opt-row{display:flex;align-items:center;gap:8px;}
    .imp-opt-num{flex-shrink:0;width:22px;height:22px;border-radius:50%;background:#e5e7eb;font-size:11px;font-weight:700;color:#6b7280;display:flex;align-items:center;justify-content:center;}
    .imp-opt-row input[type=text]{flex:1;padding:6px 9px;border:1px solid #d1d5db;border-radius:4px;font-size:12.5px;min-width:0;}
    .imp-opt-row input[type=text]:focus{border-color:#2271b1;outline:none;box-shadow:0 0 0 1px #2271b1;}
    .imp-opt-sub{color:#6b7280!important;font-style:italic;}
    </style>
        <div class="cfg-panel-body">
        <!-- ════════════════════════════════════════════════════ -->
        <!--  1 · DISPLAY & TOGGLES                               -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:0;">
            <div class="imp-section-icon" style="background:#eff6ff;color:#2563eb;"><i class="fa-solid fa-gear"></i></div>
            <div>
                <h3>Display Settings</h3>
                <p>Control what appears in the estimator and basic redirect behaviour</p>
            </div>
        </div>

        <div class="cfg-grid" style="margin-bottom:16px;">
            <div class="cfg-field">
                <label>Accent Color</label>
                <div class="cfg-color-row">
                    <input type="color" id="c_imp_accent_color" value="<?= esc_attr( $s['imp_accent_color'] ) ?>" oninput="syncColor('imp_accent_color',this.value)"/>
                    <input type="text" id="imp_accent_color" name="<?= CFG_OPTION ?>[imp_accent_color]" value="<?= esc_attr( $s['imp_accent_color'] ) ?>" maxlength="7" oninput="syncPicker('c_imp_accent_color',this.value)"/>
                </div>
            </div>
            <div class="cfg-field">
                <label>Success Redirect URL <span class="cfg-badge">optional</span></label>
                <input type="url" name="<?= CFG_OPTION ?>[imp_success_url]" value="<?= esc_url( $s['imp_success_url'] ) ?>" placeholder="/thank-you"/>
                <span class="cfg-desc">Leave blank to show results inline.</span>
            </div>
            <div class="cfg-field cfg-full">
                <label>Landing Pages <span style="font-weight:400;color:#9ca3af;">— marketing pages that lead to this estimator</span></label>
                <?php
                $imp_lp = (array)( $s['imp_landing_pages'] ?? [] );
                $imp_lp = array_map( 'intval', $imp_lp );
                $imp_all_pages = get_pages( [ 'sort_column' => 'post_title', 'sort_order' => 'ASC' ] );
                ?>
                <select name="<?= CFG_OPTION ?>[imp_landing_pages][]" multiple size="6" style="width:100%;max-width:520px;padding:6px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;">
                    <?php foreach ( $imp_all_pages as $p ): ?>
                    <option value="<?= (int)$p->ID ?>" <?= in_array( (int)$p->ID, $imp_lp, true ) ? 'selected' : '' ?>><?= esc_html( $p->post_title ) ?> <span style="color:#9ca3af;">(/<?= esc_html( $p->post_name ) ?>)</span></option>
                    <?php endforeach; ?>
                </select>
                <span class="cfg-desc">Hold <kbd>Cmd</kbd>/<kbd>Ctrl</kbd> to select multiple. Visitors who land on these pages will be tracked as part of the implant journey funnel in Analytics.</span>
            </div>
            <div class="cfg-field cfg-full">
                <label>Analytics Funnel Labels <span style="font-weight:400;color:#9ca3af;">— what each funnel row says in the Implant tab</span></label>
                <div style="display:grid;grid-template-columns:140px 1fr;gap:8px 10px;align-items:center;max-width:680px;">
                    <span style="font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Landing row</span>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_an_lbl_landing]" value="<?= esc_attr( $s['imp_an_lbl_landing'] ?? '' ) ?>" placeholder="Marketing page visit (came from landing page)"/>
                    <span style="font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Page-loaded row</span>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_an_lbl_view]" value="<?= esc_attr( $s['imp_an_lbl_view'] ?? '' ) ?>" placeholder="Visitor reached the implant estimator page"/>
                    <span style="font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;font-weight:600;">Submitted row</span>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_an_lbl_complete]" value="<?= esc_attr( $s['imp_an_lbl_complete'] ?? '' ) ?>" placeholder="Submitted form (became a lead)"/>
                </div>
                <span class="cfg-desc">Rename the meta funnel rows shown at the top/bottom of the Implant Estimator analytics tab. The individual question rows in the funnel are derived from your question editor below and update automatically.</span>
            </div>
        </div>

        <div class="imp-sw-row">
            <div class="imp-sw-info">
                <strong>Hide Site Header</strong>
                <span>Hides <code>&lt;header&gt;</code> and common nav elements on pages with this estimator</span>
            </div>
            <label class="imp-sw">
                <input type="checkbox" id="imp_hide_header" name="<?= CFG_OPTION ?>[imp_hide_header]" value="1" <?= checked( $s['imp_hide_header'], '1', false ) ?>/>
                <span class="imp-sw-slider"></span>
            </label>
        </div>

        <div class="imp-sw-row">
            <div class="imp-sw-info">
                <strong>Show "Full Arch" Path</strong>
                <span>Adds the full arch route to the router question and enables arch pricing below</span>
            </div>
            <label class="imp-sw">
                <input type="checkbox" id="imp_show_full_arch" name="<?= CFG_OPTION ?>[imp_show_full_arch]" value="1" <?= checked( $s['imp_show_full_arch'], '1', false ) ?> onchange="document.getElementById('imp-arch-price-card').classList.toggle('disabled-card',!this.checked)"/>
                <span class="imp-sw-slider"></span>
            </label>
        </div>

        <div class="imp-sw-row">
            <div class="imp-sw-info">
                <strong>Show Financing Note</strong>
                <span>Displays a financing availability message on the results screen</span>
            </div>
            <label class="imp-sw">
                <input type="checkbox" id="imp_show_financing" name="<?= CFG_OPTION ?>[imp_show_financing]" value="1" <?= checked( $s['imp_show_financing'], '1', false ) ?>/>
                <span class="imp-sw-slider"></span>
            </label>
        </div>

        <div class="imp-sw-row">
            <div class="imp-sw-info">
                <strong>Show Insurance Question</strong>
                <span>When off, single &amp; multiple tooth flows skip insurance and go straight to the summary</span>
            </div>
            <label class="imp-sw">
                <input type="checkbox" id="imp_show_insurance" name="<?= CFG_OPTION ?>[imp_show_insurance]" value="1" <?= checked( $s['imp_show_insurance'], '1', false ) ?>/>
                <span class="imp-sw-slider"></span>
            </label>
        </div>

        <div class="imp-sw-row">
            <div class="imp-sw-info">
                <strong>Show Price Range on Results</strong>
                <span>When off, a custom call-to-action is shown instead of the estimated price</span>
            </div>
            <label class="imp-sw">
                <input type="checkbox" id="imp_show_price" name="<?= CFG_OPTION ?>[imp_show_price]" value="1" <?= checked( $s['imp_show_price'], '1', false ) ?> onchange="document.getElementById('imp-price-rows').style.display=this.checked?'block':'none';document.getElementById('imp-noprice-rows').style.display=this.checked?'none':'block'"/>
                <span class="imp-sw-slider"></span>
            </label>
        </div>

        <div class="imp-sw-row">
            <div class="imp-sw-info">
                <strong>Display Single Price (instead of range)</strong>
                <span>When on, shows the single value you set below (e.g. <code>$5,000</code>) instead of a price range (<code>$3,000 – $6,000</code>).</span>
            </div>
            <label class="imp-sw">
                <input type="checkbox" id="imp_single_price" name="<?= CFG_OPTION ?>[imp_single_price]" value="1" <?= checked( $s['imp_single_price'], '1', false ) ?> onchange="document.getElementById('imp-single-value-row').style.display=this.checked?'flex':'none';"/>
                <span class="imp-sw-slider"></span>
            </label>
        </div>
        <div id="imp-single-value-row" class="cfg-grid" style="display:<?= $s['imp_single_price'] === '1' ? 'flex' : 'none' ?>;gap:14px;margin:6px 0 14px;padding:14px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;align-items:flex-end;">
            <div class="cfg-field" style="flex:1;max-width:240px;">
                <label>Single Price Value</label>
                <input type="text" name="<?= CFG_OPTION ?>[imp_single_price_value]" value="<?= esc_attr( $s['imp_single_price_value'] ?? '5000' ) ?>" maxlength="10" placeholder="5000"/>
                <span class="cfg-desc">The exact value to show as the price (without currency or commas — e.g. <code>5000</code> renders as <code><?= esc_html( $s['imp_currency'] ?? '$' ) ?>5,000</code>). Used for every path when single-price mode is on.</span>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════ -->
        <!--  2 · PRICING                                         -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#f0fdf4;color:#16a34a;"><i class="fa-solid fa-dollar-sign"></i></div>
            <div>
                <h3>Pricing Ranges</h3>
                <p>Set your min/max estimate for each tooth path. The patient sees a range like <strong>"$3,000 – $6,000"</strong> on the results screen. The bone graft add-on is added on top of the path range only when the patient selects <em>"Yes"</em> or <em>"Not sure"</em> on the bone graft question — options 1 and 3 just show a note without adding to the total.</p>
            </div>
        </div>

        <div class="cfg-grid" style="margin-bottom:14px;">
            <div class="cfg-field">
                <label>Currency Symbol</label>
                <input type="text" name="<?= CFG_OPTION ?>[imp_currency]" value="<?= esc_attr( $s['imp_currency'] ) ?>" maxlength="5" placeholder="$" style="max-width:110px;"/>
                <span class="cfg-desc">E.g. <code>$</code>, <code>CAD $</code>, <code>£</code></span>
            </div>
        </div>

        <div class="imp-pricing-grid">
            <div class="imp-price-card">
                <div class="imp-price-card-label"><span class="dot" style="background:#3b82f6;"></span> Single Tooth</div>
                <div class="imp-price-range-row">
                    <div class="cfg-field"><label>Min</label><input type="text" name="<?= CFG_OPTION ?>[imp_single_min]" value="<?= esc_attr( $s['imp_single_min'] ) ?>" maxlength="8" placeholder="3000"/></div>
                    <div class="cfg-field"><label>Max</label><input type="text" name="<?= CFG_OPTION ?>[imp_single_max]" value="<?= esc_attr( $s['imp_single_max'] ) ?>" maxlength="8" placeholder="6000"/></div>
                </div>
            </div>
            <div class="imp-price-card">
                <div class="imp-price-card-label"><span class="dot" style="background:#8b5cf6;"></span> Multiple Teeth</div>
                <div class="imp-price-range-row">
                    <div class="cfg-field"><label>Min</label><input type="text" name="<?= CFG_OPTION ?>[imp_multi_min]" value="<?= esc_attr( $s['imp_multi_min'] ) ?>" maxlength="8" placeholder="5000"/></div>
                    <div class="cfg-field"><label>Max</label><input type="text" name="<?= CFG_OPTION ?>[imp_multi_max]" value="<?= esc_attr( $s['imp_multi_max'] ) ?>" maxlength="8" placeholder="20000"/></div>
                </div>
            </div>
            <div class="imp-price-card <?= $s['imp_show_full_arch'] !== '1' ? 'disabled-card' : '' ?>" id="imp-arch-price-card">
                <div class="imp-price-card-label"><span class="dot" style="background:#10b981;"></span> Full Arch <span class="cfg-badge" style="font-size:10px;">toggle above</span></div>
                <div class="imp-price-range-row">
                    <div class="cfg-field"><label>Min</label><input type="text" name="<?= CFG_OPTION ?>[imp_arch_min]" value="<?= esc_attr( $s['imp_arch_min'] ) ?>" maxlength="8" placeholder="24000"/></div>
                    <div class="cfg-field"><label>Max</label><input type="text" name="<?= CFG_OPTION ?>[imp_arch_max]" value="<?= esc_attr( $s['imp_arch_max'] ) ?>" maxlength="8" placeholder="30000"/></div>
                </div>
            </div>
            <div class="imp-price-card">
                <div class="imp-price-card-label"><span class="dot" style="background:#f59e0b;"></span> Bone Graft Add-On</div>
                <div class="imp-price-range-row">
                    <div class="cfg-field"><label>Min</label><input type="text" name="<?= CFG_OPTION ?>[imp_graft_min]" value="<?= esc_attr( $s['imp_graft_min'] ) ?>" maxlength="8" placeholder="650"/></div>
                    <div class="cfg-field"><label>Max</label><input type="text" name="<?= CFG_OPTION ?>[imp_graft_max]" value="<?= esc_attr( $s['imp_graft_max'] ) ?>" maxlength="8" placeholder="1100"/></div>
                </div>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════ -->
        <!--  3 · QUESTION EDITOR                                 -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#fdf4ff;color:#9333ea;"><i class="fa-solid fa-pen-to-square"></i></div>
            <div>
                <h3>Question Editor</h3>
                <p>The estimator has <strong>3 paths</strong> — the patient lands on one based on the router answer. Each path asks its own questions, then optionally shows the insurance question, then shows results. <strong>Single Tooth:</strong> 1 missing tooth. <strong>Multiple Teeth:</strong> 2–5+ missing teeth. <strong>Full Arch:</strong> full-arch/denture replacement (skips insurance). Each question has a <em>Field Key</em> (sent to GHL as a custom field) and <em>Answer Options</em> — the value is what gets stored, the label is what the patient sees.</p>
            </div>
        </div>

        <style>
        .imp-q-editor-path{border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;margin-bottom:10px;}
        .imp-q-editor-path-hdr{display:flex;align-items:center;gap:10px;padding:13px 16px;cursor:pointer;background:#fafafa;user-select:none;}
        .imp-q-editor-path-hdr:hover{background:#f3f4f6;}
        .imp-q-editor-path-hdr .dot{width:10px;height:10px;border-radius:50%;flex-shrink:0;}
        .imp-q-editor-path-hdr .ttl{flex:1;font-size:13px;font-weight:700;color:#1d2327;}
        .imp-q-editor-path-hdr .chev{font-size:11px;color:#9ca3af;transition:transform .2s;}
        .imp-q-editor-path-hdr.open .chev{transform:rotate(180deg);}
        .imp-q-editor-body{display:none;padding:16px;background:#fff;border-top:1px solid #e5e7eb;}
        .imp-q-editor-body.open{display:block;}
        .imp-q-card{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;margin-bottom:10px;position:relative;}
        .imp-q-card-hdr{display:flex;align-items:center;gap:8px;margin-bottom:10px;}
        .imp-q-card-num{width:22px;height:22px;border-radius:50%;background:#e5e7eb;font-size:11px;font-weight:700;color:#6b7280;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .imp-q-card-del{margin-left:auto;background:none;border:1px solid #fca5a5;color:#ef4444;border-radius:4px;padding:3px 9px;font-size:11px;cursor:pointer;font-weight:600;}
        .imp-q-card-del:hover{background:#fef2f2;}
        .imp-q-card-fields{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px;}
        .imp-q-card-field label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#9ca3af;display:block;margin-bottom:3px;}
        .imp-q-card-field input,.imp-q-card-field select,.imp-q-card-field textarea{width:100%;padding:6px 9px;border:1px solid #d1d5db;border-radius:4px;font-size:12.5px;box-sizing:border-box;}
        .imp-q-card-field.full{grid-column:span 2;}
        .imp-q-opts-section{border-top:1px solid #e5e7eb;padding-top:10px;margin-top:4px;}
        .imp-q-opts-section label{font-size:11px;font-weight:700;text-transform:uppercase;color:#9ca3af;display:block;margin-bottom:6px;}
        .imp-opt-item{display:flex;align-items:center;gap:6px;margin-bottom:6px;}
        .imp-opt-item input{flex:1;padding:5px 8px;border:1px solid #d1d5db;border-radius:4px;font-size:12px;min-width:0;}
        .imp-opt-item input.sub{color:#9ca3af;}
        .imp-opt-del{flex-shrink:0;background:none;border:none;color:#ef4444;font-size:16px;line-height:1;cursor:pointer;padding:2px 4px;}
        .imp-add-opt-btn{background:none;border:1px dashed #d1d5db;color:#6b7280;border-radius:4px;padding:5px 12px;font-size:12px;cursor:pointer;margin-top:4px;}
        .imp-add-opt-btn:hover{border-color:#2271b1;color:#2271b1;}
        .imp-add-q-btn{width:100%;background:none;border:2px dashed #d1d5db;color:#6b7280;border-radius:8px;padding:10px;font-size:13px;cursor:pointer;margin-top:6px;}
        .imp-add-q-btn:hover{border-color:#2271b1;color:#2271b1;background:#f0f6fc;}
        .imp-router-opt-item{display:flex;align-items:center;gap:6px;margin-bottom:8px;background:#fff;border:1px solid #e5e7eb;border-radius:6px;padding:8px 10px;}
        .imp-router-opt-item input{flex:1;padding:5px 8px;border:1px solid #d1d5db;border-radius:4px;font-size:12px;min-width:0;}
        </style>

        <!-- Hidden JSON textareas (submitted with the form) -->
        <textarea name="<?= CFG_OPTION ?>[imp_router_opts]" id="imp-qs-router-json" style="display:none;"><?= esc_textarea( $s['imp_router_opts'] ) ?></textarea>
        <textarea name="<?= CFG_OPTION ?>[imp_single_qs]"   id="imp-qs-single-json"   style="display:none;"><?= esc_textarea( $s['imp_single_qs'] ) ?></textarea>
        <textarea name="<?= CFG_OPTION ?>[imp_multi_qs]"    id="imp-qs-multi-json"    style="display:none;"><?= esc_textarea( $s['imp_multi_qs'] ) ?></textarea>
        <textarea name="<?= CFG_OPTION ?>[imp_arch_qs]"     id="imp-qs-arch-json"     style="display:none;"><?= esc_textarea( $s['imp_arch_qs'] ) ?></textarea>
        <textarea name="<?= CFG_OPTION ?>[imp_ins_q]"       id="imp-qs-ins-json"      style="display:none;"><?= esc_textarea( $s['imp_ins_q'] ) ?></textarea>

        <!-- Router options editor -->
        <div class="imp-q-editor-path">
            <div class="imp-q-editor-path-hdr" onclick="impEdOpen(this,'router')">
                <span class="dot" style="background:#6b7280;"></span>
                <span class="ttl">Router Question</span>
                <span style="font-size:11px;color:#9ca3af;background:#f0f0f1;padding:2px 8px;border-radius:12px;">3 options</span>
                <span class="chev">▼</span>
            </div>
            <div class="imp-q-editor-body" id="imp-ed-router">
                <div class="imp-q-card-field full" style="margin-bottom:12px;">
                    <label>Question Title</label>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_router_title]" value="<?= esc_attr( $s['imp_router_title'] ) ?>"/>
                </div>
                <div class="imp-q-card-field full" style="margin-bottom:14px;">
                    <label>Sub-label</label>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_router_sub]" value="<?= esc_attr( $s['imp_router_sub'] ) ?>"/>
                </div>
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#9ca3af;margin-bottom:8px;">Route Options</div>
                <div id="imp-router-opts-list"></div>
                <p class="cfg-desc" style="margin-top:6px;">Note: the internal values (single / multiple / fullarch) cannot be changed as they control which question path loads.</p>
            </div>
        </div>

        <!-- Path editors -->
        <?php foreach ([
            'single'   => ['label'=>'Single Tooth Path',   'dot'=>'#3b82f6', 'count'=>'4 questions · A1–A4'],
            'multiple' => ['label'=>'Multiple Teeth Path', 'dot'=>'#8b5cf6', 'count'=>'5 questions · M1–M5'],
            'fullarch' => ['label'=>'Full Arch Path',      'dot'=>'#10b981', 'count'=>'3 questions · B1–B3'],
        ] as $path_key => $path_meta): ?>
        <div class="imp-q-editor-path">
            <div class="imp-q-editor-path-hdr" onclick="impEdOpen(this,'<?= $path_key ?>')">
                <span class="dot" style="background:<?= $path_meta['dot'] ?>;"></span>
                <span class="ttl"><?= $path_meta['label'] ?></span>
                <span style="font-size:11px;color:#9ca3af;background:#f0f0f1;padding:2px 8px;border-radius:12px;"><?= $path_meta['count'] ?></span>
                <span class="chev">▼</span>
            </div>
            <div class="imp-q-editor-body" id="imp-ed-<?= $path_key ?>"></div>
        </div>
        <?php endforeach; ?>

        <!-- Insurance editor -->
        <div class="imp-q-editor-path">
            <div class="imp-q-editor-path-hdr" onclick="impEdOpen(this,'ins')">
                <span class="dot" style="background:#f59e0b;"></span>
                <span class="ttl">Insurance Question</span>
                <span style="font-size:11px;color:#9ca3af;background:#f0f0f1;padding:2px 8px;border-radius:12px;">optional · toggle above</span>
                <span class="chev">▼</span>
            </div>
            <div class="imp-q-editor-body" id="imp-ed-ins"></div>
        </div>

        <script>
        // ── IMP QUESTION EDITOR ──────────────────────────────────
        var impEd = {
            router:   JSON.parse(document.getElementById('imp-qs-router-json').value || '[]'),
            single:   JSON.parse(document.getElementById('imp-qs-single-json').value || '[]'),
            multiple: JSON.parse(document.getElementById('imp-qs-multi-json').value || '[]'),
            fullarch: JSON.parse(document.getElementById('imp-qs-arch-json').value || '[]'),
            ins:      JSON.parse(document.getElementById('imp-qs-ins-json').value || '{}'),
        };
        var impEdRendered = {};

        function impEdSave(path) {
            var idMap = {router:'imp-qs-router-json',single:'imp-qs-single-json',multiple:'imp-qs-multi-json',fullarch:'imp-qs-arch-json',ins:'imp-qs-ins-json'};
            var el = document.getElementById(idMap[path]);
            if (el) el.value = JSON.stringify(impEd[path]);
        }

        function impEdOpen(hdr, path) {
            hdr.classList.toggle('open');
            var body = hdr.nextElementSibling;
            body.classList.toggle('open');
            if (!impEdRendered[path]) { impEdRendered[path] = true; impEdRender(path); }
        }

        function impEdRender(path) {
            if (path === 'router') { impEdRenderRouter(); return; }
            if (path === 'ins')    { impEdRenderSingleQ('ins', impEd.ins); return; }
            var qs = impEd[path];
            var body = document.getElementById('imp-ed-' + path);
            body.innerHTML = '';
            // Add button must come first so impEdRenderQ can insertBefore it
            var addBtn = document.createElement('button');
            addBtn.type = 'button'; addBtn.className = 'imp-add-q-btn';
            addBtn.textContent = '+ Add Question';
            (function(p){ addBtn.onclick = function(){ impEdAddQ(p); }; })(path);
            body.appendChild(addBtn);
            for (var i = 0; i < qs.length; i++) impEdRenderQ(path, i, body);
        }

        function impEdRenderRouter() {
            var list = document.getElementById('imp-router-opts-list');
            list.innerHTML = '';
            var opts = impEd.router;
            for (var i = 0; i < opts.length; i++) {
                (function(idx){
                    var o = opts[idx];
                    var row = document.createElement('div'); row.className = 'imp-router-opt-item';
                    row.innerHTML = '<span style="font-size:11px;font-weight:700;color:#9ca3af;flex-shrink:0;width:56px;">' + o.val + '</span>'
                        + '<input type="text" placeholder="Label" value="' + escHtml(o.label) + '"/>'
                        + '<input type="text" placeholder="Sub-label" value="' + escHtml(o.sub||'') + '" class="sub"/>';
                    var inputs = row.querySelectorAll('input');
                    inputs[0].oninput = function(){ impEd.router[idx].label = this.value; impEdSave('router'); };
                    inputs[1].oninput = function(){ impEd.router[idx].sub   = this.value; impEdSave('router'); };
                    list.appendChild(row);
                })(i);
            }
        }

        function impEdRenderSingleQ(path, q) {
            var body = document.getElementById('imp-ed-' + path);
            body.innerHTML = '';
            var card = impEdMakeQCard(path, 0, q, false);
            body.appendChild(card);
        }

        function impEdRenderQ(path, qi, container) {
            var q = impEd[path][qi];
            var card = impEdMakeQCard(path, qi, q, true);
            container.insertBefore(card, container.lastElementChild); // before add-btn
        }

        function impEdMakeQCard(path, qi, q, canDelete) {
            var isSingleQ = (path === 'ins');
            var card = document.createElement('div'); card.className = 'imp-q-card';
            card.id = 'imp-qcard-' + path + '-' + qi;

            var hdr = document.createElement('div'); hdr.className = 'imp-q-card-hdr';
            var num = document.createElement('span'); num.className = 'imp-q-card-num'; num.textContent = qi+1;
            hdr.appendChild(num);
            var titleSpan = document.createElement('span');
            titleSpan.style = 'flex:1;font-size:12.5px;color:#374151;font-weight:600;';
            titleSpan.textContent = q.title || 'New Question';
            hdr.appendChild(titleSpan);
            if (canDelete) {
                var upBtn = document.createElement('button'); upBtn.type='button'; upBtn.title='Move up';
                upBtn.style='background:none;border:1px solid #d1d5db;border-radius:4px;padding:1px 6px;cursor:pointer;font-size:12px;color:#6b7280;margin-right:2px;';
                upBtn.textContent='↑';
                (function(p,i){ upBtn.onclick = function(e){ e.stopPropagation(); impEdMoveQ(p, i, -1); }; })(path, qi);
                hdr.appendChild(upBtn);
                var dnBtn = document.createElement('button'); dnBtn.type='button'; dnBtn.title='Move down';
                dnBtn.style='background:none;border:1px solid #d1d5db;border-radius:4px;padding:1px 6px;cursor:pointer;font-size:12px;color:#6b7280;margin-right:6px;';
                dnBtn.textContent='↓';
                (function(p,i){ dnBtn.onclick = function(e){ e.stopPropagation(); impEdMoveQ(p, i, +1); }; })(path, qi);
                hdr.appendChild(dnBtn);
                var delBtn = document.createElement('button'); delBtn.type='button'; delBtn.className='imp-q-card-del'; delBtn.textContent='x Remove';
                (function(p,i){ delBtn.onclick = function(){ impEdDelQ(p, i); }; })(path, qi);
                hdr.appendChild(delBtn);
            }
            card.appendChild(hdr);

            var fields = document.createElement('div'); fields.className = 'imp-q-card-fields';

            // Title
            var titleF = impEdField('Question Title', 'full');
            var titleIn = document.createElement('input'); titleIn.type='text'; titleIn.value = q.title||'';
            titleIn.oninput = (function(p,i,ts){ return function(){
                var data = isSingleQ ? impEd[p] : impEd[p][i];
                data.title = this.value; impEdSave(p); ts.textContent = this.value||'New Question';
            }; })(path, qi, titleSpan);
            titleF.appendChild(titleIn); fields.appendChild(titleF);

            // Subtitle
            var subF = impEdField('Sub-text (optional)', 'full');
            var subIn = document.createElement('input'); subIn.type='text'; subIn.value = q.subtitle||'';
            subIn.oninput = (function(p,i){ return function(){
                var data = isSingleQ ? impEd[p] : impEd[p][i];
                data.subtitle = this.value; impEdSave(p);
            }; })(path, qi);
            subF.appendChild(subIn); fields.appendChild(subF);

            // Field key
            var fkF = impEdField('Field Key (GHL)');
            var fkIn = document.createElement('input'); fkIn.type='text'; fkIn.value = q.field||'';
            fkIn.style.fontFamily='monospace';
            fkIn.oninput = (function(p,i){ return function(){
                var data = isSingleQ ? impEd[p] : impEd[p][i];
                data.field = this.value; impEdSave(p);
            }; })(path, qi);
            fkF.appendChild(fkIn); fields.appendChild(fkF);

            // Sidebar label
            var slF = impEdField('Sidebar Label');
            var slIn = document.createElement('input'); slIn.type='text'; slIn.placeholder='e.g. Location: (shown in profile sidebar)'; slIn.value = q.sidebar_label||'';
            slIn.oninput = (function(p,i){ return function(){
                var data = isSingleQ ? impEd[p] : impEd[p][i];
                data.sidebar_label = this.value; impEdSave(p);
            }; })(path, qi);
            slF.appendChild(slIn); fields.appendChild(slF);

            // Type
            var typeF = impEdField('Type');
            var typeSel = document.createElement('select');
            typeSel.innerHTML = '<option value="radio">Button Cards (radio)</option><option value="dropdown">Dropdown</option><option value="text">Short Text</option><option value="textarea">Long Text</option>';
            typeSel.value = q.type || 'radio';
            var optsSection; // reference set below
            typeSel.onchange = (function(p,i,os){ return function(){
                var data = isSingleQ ? impEd[p] : impEd[p][i];
                data.type = this.value; impEdSave(p);
                if (os) os.style.display = (this.value==='radio'||this.value==='dropdown') ? 'block' : 'none';
            }; });
            typeF.appendChild(typeSel); fields.appendChild(typeF);

            // Required toggle
            var reqF = document.createElement('div'); reqF.className = 'imp-q-card-field full';
            var reqWrap = document.createElement('div');
            reqWrap.style = 'display:flex;align-items:center;gap:8px;cursor:pointer;padding:2px 0;';
            var reqChk = document.createElement('input'); reqChk.type='checkbox'; reqChk.style='cursor:pointer;width:auto;';
            reqChk.checked = q.required !== false;
            reqChk.onchange = (function(p,i){ return function(){
                var data = isSingleQ ? impEd[p] : impEd[p][i];
                data.required = this.checked; impEdSave(p);
            }; })(path, qi);
            var reqText = document.createElement('span');
            reqText.style = 'font-size:12px;color:#374151;line-height:1.4;';
            reqText.textContent = 'Required — must select an answer to continue (uncheck to show a Skip button)';
            reqWrap.appendChild(reqChk); reqWrap.appendChild(reqText);
            reqWrap.onclick = function(e){ if(e.target !== reqChk){ reqChk.checked = !reqChk.checked; reqChk.dispatchEvent(new Event('change')); } };
            reqF.appendChild(reqWrap); fields.appendChild(reqF);

            card.appendChild(fields);

            // Options section (radio/dropdown only)
            var showOpts = (q.type === 'radio' || q.type === 'dropdown' || !q.type);
            optsSection = document.createElement('div'); optsSection.className = 'imp-q-opts-section';
            optsSection.style.display = showOpts ? 'block' : 'none';
            // wire up typeSel now we have optsSection
            typeSel.onchange = (function(p,i,os){ return function(){
                var data = isSingleQ ? impEd[p] : impEd[p][i];
                data.type = this.value; impEdSave(p);
                os.style.display = (this.value==='radio'||this.value==='dropdown') ? 'block' : 'none';
            }; })(path, qi, optsSection);

            var optsLabel = document.createElement('label'); optsLabel.textContent='Answer Options';
            optsSection.appendChild(optsLabel);

            // Explainer for value column + pricing algorithm
            var optsHelp = document.createElement('div');
            optsHelp.style = 'background:#f0f6ff;border:1px solid #bfdbfe;border-radius:6px;padding:10px 12px;margin-bottom:10px;font-size:11.5px;color:#1d4ed8;line-height:1.7;';
            optsHelp.innerHTML = '<strong style="display:block;margin-bottom:4px;"><i class="fa-solid fa-circle-info" style="margin-right:5px;"></i>How option values work</strong>'
              + '<b>Value (internal)</b> — stored in GHL and shown in the estimate sidebar. Must be unique within this question.<br>'
              + '<b>Label</b> — what the patient sees on the button.<br>'
              + '<b>Sub-label</b> — optional smaller text beneath the label.<br>'
              + '<hr style="border:none;border-top:1px solid #bfdbfe;margin:7px 0;">'
              + '<strong>Pricing algorithm (teethCount field only)</strong><br>'
              + 'When the field key is <code style="background:#dbeafe;padding:1px 4px;border-radius:3px;font-size:11px;">teethCount</code>, the value controls how the price is calculated:<br>'
              + '&bull; <b>Numeric value</b> (e.g. <code style="background:#dbeafe;padding:1px 4px;border-radius:3px;font-size:11px;">2</code>, <code style="background:#dbeafe;padding:1px 4px;border-radius:3px;font-size:11px;">3</code>, <code style="background:#dbeafe;padding:1px 4px;border-radius:3px;font-size:11px;">4</code>) — multiplies the single-tooth price by that number. The result is capped at the configured Multiple max.<br>'
              + '&bull; <b>Non-numeric value</b> (e.g. <code style="background:#dbeafe;padding:1px 4px;border-radius:3px;font-size:11px;">5plus</code>) — skips multiplication and shows the flat Multiple Min&ndash;Max range directly. Use this for "5 or more" style options.<br>'
              + '<b>All other field keys</b> — values are informational only; they do not affect pricing.';
            optsSection.appendChild(optsHelp);

            var optsList = document.createElement('div'); optsList.id = 'imp-opts-' + path + '-' + qi;
            optsSection.appendChild(optsList);
            var addOptBtn = document.createElement('button'); addOptBtn.type='button'; addOptBtn.className='imp-add-opt-btn'; addOptBtn.textContent='+ Add Option';
            (function(p,i,ol){ addOptBtn.onclick = function(){ impEdAddOpt(p,i,ol); }; })(path, qi, optsList);
            optsSection.appendChild(addOptBtn);
            card.appendChild(optsSection);

            // Render existing opts
            var opts = q.opts || [];
            for (var oi=0; oi<opts.length; oi++) impEdRenderOpt(path, qi, oi, optsList, isSingleQ);

            return card;
        }

        function impEdRenderOpt(path, qi, oi, container, isSingleQ) {
            var q = isSingleQ ? impEd[path] : impEd[path][qi];
            var o = (q.opts || [])[oi]; if (!o) return;
            var row = document.createElement('div'); row.className='imp-opt-item'; row.id='imp-opt-'+path+'-'+qi+'-'+oi;
            var numSpan = document.createElement('span');
            numSpan.style='flex-shrink:0;width:20px;height:20px;border-radius:50%;background:#e5e7eb;font-size:11px;font-weight:700;color:#6b7280;display:flex;align-items:center;justify-content:center;';
            numSpan.textContent = oi+1;
            row.appendChild(numSpan);
            var valIn = document.createElement('input'); valIn.type='text'; valIn.placeholder='value (internal)'; valIn.value=o.val||'';
            valIn.style.fontFamily='monospace';
            var lblIn = document.createElement('input'); lblIn.type='text'; lblIn.placeholder='Label'; lblIn.value=o.label||'';
            var subIn = document.createElement('input'); subIn.type='text'; subIn.placeholder='Sub-label (opt)'; subIn.value=o.sub||''; subIn.className='sub';
            valIn.oninput = (function(p,qi,oi,isSQ){ return function(){ var q2=isSQ?impEd[p]:impEd[p][qi]; if(q2.opts&&q2.opts[oi])q2.opts[oi].val=this.value; impEdSave(p); }; })(path,qi,oi,isSingleQ);
            lblIn.oninput = (function(p,qi,oi,isSQ){ return function(){ var q2=isSQ?impEd[p]:impEd[p][qi]; if(q2.opts&&q2.opts[oi])q2.opts[oi].label=this.value; impEdSave(p); }; })(path,qi,oi,isSingleQ);
            subIn.oninput = (function(p,qi,oi,isSQ){ return function(){ var q2=isSQ?impEd[p]:impEd[p][qi]; if(q2.opts&&q2.opts[oi])q2.opts[oi].sub=this.value; impEdSave(p); }; })(path,qi,oi,isSingleQ);
            var delBtn = document.createElement('button'); delBtn.type='button'; delBtn.className='imp-opt-del'; delBtn.innerHTML='&times;';
            (function(p,qi,oi,isSQ,c){ delBtn.onclick = function(){
                var q2=isSQ?impEd[p]:impEd[p][qi]; if(q2.opts) q2.opts.splice(oi,1); impEdSave(p);
                // re-render whole card opts
                var container2=document.getElementById('imp-opts-'+p+'-'+qi); if(!container2)return;
                container2.innerHTML='';
                var newOpts=(isSQ?impEd[p]:impEd[p][qi]).opts||[];
                for(var k=0;k<newOpts.length;k++) impEdRenderOpt(p,qi,k,container2,isSQ);
            }; })(path,qi,oi,isSingleQ,container);
            row.appendChild(valIn); row.appendChild(lblIn); row.appendChild(subIn); row.appendChild(delBtn);
            container.appendChild(row);
        }

        function impEdAddOpt(path, qi, container) {
            var isSQ = (path==='ins');
            var q = isSQ ? impEd[path] : impEd[path][qi];
            if (!q.opts) q.opts = [];
            q.opts.push({val:'',label:'',sub:''});
            impEdSave(path);
            impEdRenderOpt(path, qi, q.opts.length-1, container, isSQ);
        }

        function impEdAddQ(path) {
            var newQ = {id:path+'_q'+(impEd[path].length+1),title:'New Question',subtitle:'',type:'radio',field:'customField'+(impEd[path].length+1),opts:[{val:'yes',label:'Yes',sub:''},{val:'no',label:'No',sub:''}]};
            impEd[path].push(newQ);
            impEdSave(path);
            // re-render
            impEdRendered[path] = false;
            impEdRender(path);
        }

        function impEdDelQ(path, qi) {
            if (!confirm('Remove this question?')) return;
            impEd[path].splice(qi, 1);
            impEdSave(path);
            impEdRendered[path] = false;
            impEdRender(path);
        }

        function impEdMoveQ(path, qi, dir) {
            var qs = impEd[path];
            var target = qi + dir;
            if (target < 0 || target >= qs.length) return;
            var tmp = qs[qi]; qs[qi] = qs[target]; qs[target] = tmp;
            impEdSave(path);
            impEdRendered[path] = false;
            impEdRender(path);
        }

        function impEdField(labelText, cls) {
            var f = document.createElement('div'); f.className='imp-q-card-field'+(cls?' '+cls:'');
            var lbl = document.createElement('label'); lbl.textContent=labelText;
            f.appendChild(lbl); return f;
        }

        function escHtml(s) {
            return String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        }
        </script>

        <!-- ════════════════════════════════════════════════════ -->
        <!--  4 · INTRO SCREEN                                    -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#fff7ed;color:#ea580c;"><i class="fa-solid fa-house"></i></div>
            <div>
                <h3>Intro Screen</h3>
                <p>The first thing patients see before they start the estimator</p>
            </div>
        </div>

        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field cfg-full">
                    <label>Badge / Tag Text <span style="font-weight:400;color:#9ca3af;">— small pill above the heading</span></label>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_intro_title]" value="<?= esc_attr( $s['imp_intro_title'] ) ?>"/>
                </div>
                <div class="cfg-field cfg-full">
                    <label>Main Heading</label>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_intro_heading]" value="<?= esc_attr( $s['imp_intro_heading'] ) ?>"/>
                </div>
                <div class="cfg-field cfg-full">
                    <label>Subtitle Paragraph</label>
                    <textarea name="<?= CFG_OPTION ?>[imp_intro_subtitle]"><?= esc_textarea( $s['imp_intro_subtitle'] ) ?></textarea>
                </div>
                <div class="cfg-field cfg-full">
                    <label>Bullet Points <span style="font-weight:400;color:#9ca3af;">— one per line</span></label>
                    <textarea name="<?= CFG_OPTION ?>[imp_intro_bullets]"><?= esc_textarea( $s['imp_intro_bullets'] ) ?></textarea>
                </div>
                <div class="cfg-field">
                    <label>Button Text</label>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_intro_btn]" value="<?= esc_attr( $s['imp_intro_btn'] ) ?>"/>
                </div>
                <div class="cfg-field">
                    <label>Button URL <span style="font-weight:400;color:#9ca3af;">— leave blank to start quiz</span></label>
                    <input type="url" name="<?= CFG_OPTION ?>[imp_intro_btn_url]" value="<?= esc_attr( $s['imp_intro_btn_url'] ) ?>" placeholder="https://… (optional, overrides quiz start)"/>
                    <span class="cfg-desc">If set, clicking the button navigates to this URL instead of launching the quiz.</span>
                </div>
                <!-- ── Optional toggle-controlled blocks ── -->
                <div class="cfg-field cfg-full" style="margin-top:6px;padding:12px 14px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                        <input type="checkbox" name="<?= CFG_OPTION ?>[imp_intro_trust_show]" value="1" <?= checked( $s['imp_intro_trust_show'], '1', false ) ?>/>
                        Show trust strip
                    </label>
                    <p class="cfg-desc" style="margin:0 0 6px;">Off by default. Renders under the intro bullets — e.g. <em>★ 5.0 · 90+ Google reviews · Your Practice Name, City</em>.</p>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_intro_trust_text]" value="<?= esc_attr( $s['imp_intro_trust_text'] ) ?>" placeholder="★ 5.0 · 90+ Google reviews · Mill Street Dental Studio, Georgetown ON"/>
                </div>
                <div class="cfg-field cfg-full" style="margin-top:4px;padding:12px 14px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                        <input type="checkbox" name="<?= CFG_OPTION ?>[imp_intro_micro_show]" value="1" <?= checked( $s['imp_intro_micro_show'], '1', false ) ?>/>
                        Show microcopy under the CTA
                    </label>
                    <p class="cfg-desc" style="margin:0 0 6px;">Off by default. Reassurance line directly under the CTA button — e.g. <em>No payment info required. No commitment. Just clarity.</em></p>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_intro_micro_text]" value="<?= esc_attr( $s['imp_intro_micro_text'] ) ?>" placeholder="No payment info required. No commitment. Just clarity."/>
                </div>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════ -->
        <!--  5 · RESULTS SCREEN                                  -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#f0fdf4;color:#16a34a;"><i class="fa-solid fa-chart-bar"></i></div>
            <div>
                <h3>Results Screen</h3>
                <p>What the patient sees after completing the quiz</p>
            </div>
        </div>

        <!-- Price shown -->
        <div id="imp-price-rows" style="display:<?= $s['imp_show_price'] === '1' ? 'block' : 'none' ?>;">
            <div class="cfg-card-section">
                <h4 style="display:flex;align-items:center;gap:8px;"><span style="background:#dcfce7;color:#166534;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:700;">PRICE SHOWN</span> Results Screen</h4>
                <div class="cfg-grid">
                    <div class="cfg-field"><label>Title <span style="font-weight:400;color:#9ca3af;">— small label above price</span></label><input type="text" name="<?= CFG_OPTION ?>[imp_result_title]" value="<?= esc_attr( $s['imp_result_title'] ) ?>"/></div>
                    <div class="cfg-field cfg-full"><label>Subtitle <span style="font-weight:400;color:#9ca3af;">— shown below title, above price</span></label><textarea name="<?= CFG_OPTION ?>[imp_result_subtitle]"><?= esc_textarea( $s['imp_result_subtitle'] ) ?></textarea></div>
                    <div class="cfg-field cfg-full" style="color:#6b7280;font-size:12px;padding:8px 10px;background:#f9fafb;border-radius:6px;">Financing note text is configured in the <strong>Lead Capture Form</strong> section below.</div>
                </div>
            </div>
            <div class="cfg-card-section">
                <h4>Price Suffix by Path</h4>
                <div class="imp-result-suffix-grid">
                    <div class="cfg-field"><div class="imp-q-label" style="color:#3b82f6;">Single Tooth</div><input type="text" name="<?= CFG_OPTION ?>[imp_result_single_suffix]" value="<?= esc_attr( $s['imp_result_single_suffix'] ) ?>"/></div>
                    <div class="cfg-field"><div class="imp-q-label" style="color:#8b5cf6;">Multiple Teeth</div><input type="text" name="<?= CFG_OPTION ?>[imp_result_multiple_suffix]" value="<?= esc_attr( $s['imp_result_multiple_suffix'] ) ?>"/></div>
                    <div class="cfg-field"><div class="imp-q-label" style="color:#10b981;">Full Arch</div><input type="text" name="<?= CFG_OPTION ?>[imp_result_fullarch_suffix]" value="<?= esc_attr( $s['imp_result_fullarch_suffix'] ) ?>"/></div>
                </div>
            </div>

            <!-- ── What's Included ── -->
            <div class="cfg-card-section">
                <h4>What's Included in the Estimate</h4>
                <p class="cfg-desc" style="margin:0 0 14px;">Toggle each item on or off. These appear as a checklist inside the price card on the result screen. Add or remove items freely.</p>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;">
                    <!-- Single / Multiple path -->
                    <div>
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#3b82f6;margin-bottom:10px;">Single &amp; Multiple Teeth</div>
                        <div id="imp-single-includes-list" style="display:flex;flex-direction:column;gap:8px;">
                        <?php
                        $si_raw = json_decode( $s['imp_single_includes'] ?? '[]', true ) ?: [];
                        foreach ( $si_raw as $idx => $inc ):
                        ?>
                        <div class="imp-inc-row" style="display:flex;align-items:center;gap:8px;">
                            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;flex:1;min-width:0;">
                                <input type="checkbox" name="<?= CFG_OPTION ?>[imp_single_includes_chk][<?= $idx ?>]" value="1" <?= ! empty($inc['enabled']) ? 'checked' : '' ?> style="width:15px;height:15px;accent-color:#3b82f6;flex-shrink:0;"/>
                                <input type="text" name="<?= CFG_OPTION ?>[imp_single_includes_lbl][<?= $idx ?>]" value="<?= esc_attr( $inc['label'] ) ?>" style="flex:1;min-width:0;border:1px solid #ddd;border-radius:5px;padding:5px 8px;font-size:13px;"/>
                            </label>
                            <button type="button" onclick="impRemoveIncRow(this)" style="flex-shrink:0;width:24px;height:24px;display:flex;align-items:center;justify-content:center;background:none;border:1px solid #ddd;border-radius:4px;cursor:pointer;color:#9ca3af;" title="Remove">&times;</button>
                        </div>
                        <?php endforeach; ?>
                        </div>
                        <button type="button" onclick="impAddIncRow('imp-single-includes-list','<?= CFG_OPTION ?>','imp_single_includes_chk','imp_single_includes_lbl')" style="margin-top:8px;font-size:12px;padding:5px 12px;border:1px dashed #3b82f6;border-radius:5px;background:none;color:#3b82f6;cursor:pointer;">+ Add item</button>
                    </div>
                    <!-- Full Arch path -->
                    <div>
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#10b981;margin-bottom:10px;">Full Arch</div>
                        <div id="imp-arch-includes-list" style="display:flex;flex-direction:column;gap:8px;">
                        <?php
                        $ai_raw = json_decode( $s['imp_fullarch_includes'] ?? '[]', true ) ?: [];
                        foreach ( $ai_raw as $idx => $inc ):
                        ?>
                        <div class="imp-inc-row" style="display:flex;align-items:center;gap:8px;">
                            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;flex:1;min-width:0;">
                                <input type="checkbox" name="<?= CFG_OPTION ?>[imp_fullarch_includes_chk][<?= $idx ?>]" value="1" <?= ! empty($inc['enabled']) ? 'checked' : '' ?> style="width:15px;height:15px;accent-color:#10b981;flex-shrink:0;"/>
                                <input type="text" name="<?= CFG_OPTION ?>[imp_fullarch_includes_lbl][<?= $idx ?>]" value="<?= esc_attr( $inc['label'] ) ?>" style="flex:1;min-width:0;border:1px solid #ddd;border-radius:5px;padding:5px 8px;font-size:13px;"/>
                            </label>
                            <button type="button" onclick="impRemoveIncRow(this)" style="flex-shrink:0;width:24px;height:24px;display:flex;align-items:center;justify-content:center;background:none;border:1px solid #ddd;border-radius:4px;cursor:pointer;color:#9ca3af;" title="Remove">&times;</button>
                        </div>
                        <?php endforeach; ?>
                        </div>
                        <button type="button" onclick="impAddIncRow('imp-arch-includes-list','<?= CFG_OPTION ?>','imp_fullarch_includes_chk','imp_fullarch_includes_lbl')" style="margin-top:8px;font-size:12px;padding:5px 12px;border:1px dashed #10b981;border-radius:5px;background:none;color:#10b981;cursor:pointer;">+ Add item</button>
                    </div>
                </div>
                <p class="cfg-desc" style="margin-top:10px;">Checked items are displayed. Unchecked items are hidden but saved for easy re-enabling.</p>
            </div>

            <!-- ── Bone Grafting Display ── -->
            <div class="cfg-card-section">
                <h4>Bone Grafting — How to Display It</h4>
                <p class="cfg-desc" style="margin:0 0 14px;">If the patient indicates they may need bone grafting, how should it appear on their estimate?</p>
                <?php $gd = $s['imp_graft_display'] ?? 'addon'; ?>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:10px 12px;border:2px solid <?= $gd==='mention' ? '#3b82f6' : '#e5e7eb' ?>;border-radius:8px;background:<?= $gd==='mention' ? '#eff6ff' : '#fff' ?>;">
                        <input type="radio" name="<?= CFG_OPTION ?>[imp_graft_display]" value="mention" <?= checked('mention',$gd,false) ?> style="margin-top:2px;accent-color:#3b82f6;" onchange="impGraftStyleUpdate(this)"/>
                        <div><strong style="font-size:13px;">Mentioned as "may be required"</strong><br><span style="font-size:12px;color:#6b7280;">Shows a note that bone grafting may be needed, with the price range listed as a possible extra cost per area.</span></div>
                    </label>
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:10px 12px;border:2px solid <?= $gd==='included' ? '#3b82f6' : '#e5e7eb' ?>;border-radius:8px;background:<?= $gd==='included' ? '#eff6ff' : '#fff' ?>;">
                        <input type="radio" name="<?= CFG_OPTION ?>[imp_graft_display]" value="included" <?= checked('included',$gd,false) ?> style="margin-top:2px;accent-color:#3b82f6;" onchange="impGraftStyleUpdate(this)"/>
                        <div><strong style="font-size:13px;">Included within the higher end of the range</strong><br><span style="font-size:12px;color:#6b7280;">No separate note is shown. The graft cost is assumed to be factored into your price range already.</span></div>
                    </label>
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:10px 12px;border:2px solid <?= $gd==='addon' ? '#3b82f6' : '#e5e7eb' ?>;border-radius:8px;background:<?= $gd==='addon' ? '#eff6ff' : '#fff' ?>;">
                        <input type="radio" name="<?= CFG_OPTION ?>[imp_graft_display]" value="addon" <?= checked('addon',$gd,false) ?> style="margin-top:2px;accent-color:#3b82f6;" onchange="impGraftStyleUpdate(this)"/>
                        <div><strong style="font-size:13px;">Clearly stated as an additional procedure if required</strong><br><span style="font-size:12px;color:#6b7280;">Adds a clear note: bone grafting is an additional procedure if needed, at approximately the price range per area.</span></div>
                    </label>
                </div>
            </div>

            <!-- ── Extraction Fees ── -->
            <div class="cfg-card-section">
                <h4>Extractions — Separate Fee Note</h4>
                <p class="cfg-desc" style="margin:0 0 14px;">Turn on if extractions are <strong>not</strong> included in your implant fees. A note with the typical extraction cost is shown on the result screen only when the patient says a tooth still needs to be removed (single / multiple), or has failing teeth / teeth beyond repair (full arch). The range is shown as a separate cost — it is not added to the implant estimate.</p>
                <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:12px;cursor:pointer;">
                    <input type="checkbox" name="<?= CFG_OPTION ?>[imp_extract_enabled]" value="1" <?= checked( $s['imp_extract_enabled'] ?? '0', '1', false ) ?> style="accent-color:#3b82f6;"/>
                    Show extraction fee note (extractions not included)
                </label>
                <div class="cfg-grid">
                    <div class="cfg-field"><label>Single / multiple — per tooth, min</label><input type="text" name="<?= CFG_OPTION ?>[imp_extract_single_min]" value="<?= esc_attr( $s['imp_extract_single_min'] ?? '100' ) ?>"/></div>
                    <div class="cfg-field"><label>Single / multiple — per tooth, max</label><input type="text" name="<?= CFG_OPTION ?>[imp_extract_single_max]" value="<?= esc_attr( $s['imp_extract_single_max'] ?? '300' ) ?>"/></div>
                    <div class="cfg-field"><label>Full arch — per tooth, min</label><input type="text" name="<?= CFG_OPTION ?>[imp_extract_arch_min]" value="<?= esc_attr( $s['imp_extract_arch_min'] ?? '100' ) ?>"/></div>
                    <div class="cfg-field"><label>Full arch — per tooth, max</label><input type="text" name="<?= CFG_OPTION ?>[imp_extract_arch_max]" value="<?= esc_attr( $s['imp_extract_arch_max'] ?? '300' ) ?>"/></div>
                </div>
            </div>

            <!-- ── CTA Buttons ── -->
            <div class="cfg-card-section">
                <h4>Call-to-Action Buttons</h4>
                <p class="cfg-desc" style="margin:0 0 14px;">Configure the buttons shown at the bottom of the result screen. Each can be toggled on/off independently.</p>
                <div style="display:flex;flex-direction:column;gap:16px;">
                    <!-- Book button -->
                    <div style="padding:14px;border:1px solid #e5e7eb;border-radius:8px;">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
                            <label style="display:flex;align-items:center;gap:6px;font-weight:600;font-size:13px;cursor:pointer;">
                                <input type="checkbox" name="<?= CFG_OPTION ?>[imp_cta_book_enabled]" value="1" <?= checked('1',$s['imp_cta_book_enabled']??'1',false) ?> style="accent-color:#2271b1;"/>
                                Primary Button (Book)
                            </label>
                            <span style="font-size:11px;color:#6b7280;">filled style</span>
                        </div>
                        <div class="cfg-grid" style="--cols:2;">
                            <div class="cfg-field"><label>Label</label><input type="text" name="<?= CFG_OPTION ?>[imp_cta_book_label]" value="<?= esc_attr( $s['imp_cta_book_label'] ) ?>" placeholder="Book My Consultation"/></div>
                            <div class="cfg-field"><label>Redirect URL <span class="cfg-badge">required</span></label><input type="url" name="<?= CFG_OPTION ?>[imp_cta_book_url]" value="<?= esc_url( $s['imp_cta_book_url'] ) ?>" placeholder="e.g. /thank-you or booking page URL"/><p class="cfg-desc" style="margin:4px 0 0;">Where to send the patient when they click this button on the results screen. UTM params are forwarded automatically.</p></div>
                        </div>
                    </div>
                    <!-- Call button -->
                    <div style="padding:14px;border:1px solid #e5e7eb;border-radius:8px;">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
                            <label style="display:flex;align-items:center;gap:6px;font-weight:600;font-size:13px;cursor:pointer;">
                                <input type="checkbox" name="<?= CFG_OPTION ?>[imp_cta_call_enabled]" value="1" <?= checked('1',$s['imp_cta_call_enabled']??'0',false) ?> style="accent-color:#2271b1;"/>
                                Secondary Button (Call)
                            </label>
                            <span style="font-size:11px;color:#6b7280;">outline style — requires phone number</span>
                        </div>
                        <div class="cfg-grid" style="--cols:2;">
                            <div class="cfg-field"><label>Label</label><input type="text" name="<?= CFG_OPTION ?>[imp_cta_call_label]" value="<?= esc_attr( $s['imp_cta_call_label'] ) ?>" placeholder="Call the Office"/></div>
                            <div class="cfg-field"><label>Phone Number</label><input type="tel" name="<?= CFG_OPTION ?>[imp_cta_phone]" value="<?= esc_attr( $s['imp_cta_phone'] ) ?>" placeholder="+1 (555) 000-0000"/></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ── Result Info Sections ── -->
            <div class="cfg-card-section">
                <h4>Info Sections Below Price Card</h4>
                <p class="cfg-desc" style="margin:0 0 14px;">The three informational boxes shown below the price on the result screen. Each section has a title and a list of bullet points. Add, remove, or reorder freely.</p>
                <div id="imp-sections-editor" style="display:flex;flex-direction:column;gap:16px;">
                <?php
                $secs = json_decode( $s['imp_result_sections'] ?? '[]', true ) ?: [];
                foreach ( $secs as $si => $sec ):
                ?>
                <div class="imp-sec-block" style="border:1px solid #e5e7eb;border-radius:8px;padding:14px;">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">
                        <input type="text" name="<?= CFG_OPTION ?>[imp_result_sections_title][<?= $si ?>]" value="<?= esc_attr( $sec['title'] ) ?>" placeholder="Section title" style="flex:1;border:1px solid #ddd;border-radius:5px;padding:6px 10px;font-size:13px;font-weight:600;"/>
                        <button type="button" onclick="impRemoveSection(this)" style="width:28px;height:28px;display:flex;align-items:center;justify-content:center;background:none;border:1px solid #ddd;border-radius:4px;cursor:pointer;color:#9ca3af;flex-shrink:0;" title="Remove section">&times;</button>
                    </div>
                    <div class="imp-sec-items" style="display:flex;flex-direction:column;gap:6px;margin-bottom:8px;">
                    <?php foreach ( ( $sec['items'] ?? [] ) as $ii => $item ): ?>
                    <div class="imp-sec-item-row" style="display:flex;align-items:center;gap:6px;">
                        <span style="color:#9ca3af;font-size:14px;">&#9675;</span>
                        <input type="text" name="<?= CFG_OPTION ?>[imp_result_sections_items][<?= $si ?>][]" value="<?= esc_attr( $item ) ?>" placeholder="Bullet text" style="flex:1;border:1px solid #ddd;border-radius:5px;padding:5px 8px;font-size:13px;"/>
                        <button type="button" onclick="impRemoveSecItem(this)" style="width:22px;height:22px;display:flex;align-items:center;justify-content:center;background:none;border:1px solid #ddd;border-radius:4px;cursor:pointer;color:#9ca3af;flex-shrink:0;">&times;</button>
                    </div>
                    <?php endforeach; ?>
                    </div>
                    <button type="button" onclick="impAddSecItem(this)" style="font-size:12px;padding:4px 10px;border:1px dashed #9ca3af;border-radius:5px;background:none;color:#6b7280;cursor:pointer;">+ Add bullet</button>
                </div>
                <?php endforeach; ?>
                </div>
                <button type="button" onclick="impAddSection()" style="margin-top:10px;font-size:12px;padding:6px 14px;border:1px dashed #2271b1;border-radius:5px;background:none;color:#2271b1;cursor:pointer;">+ Add section</button>
            </div>
        </div>

        <!-- Price hidden -->
        <div id="imp-noprice-rows" style="display:<?= $s['imp_show_price'] === '1' ? 'none' : 'block' ?>;">
            <div class="cfg-card-section" style="border-left:3px solid #2271b1;">
                <h4 style="display:flex;align-items:center;gap:8px;"><span style="background:#dbeafe;color:#1e40af;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:700;">PRICE HIDDEN</span> Results Screen</h4>
                <p class="cfg-desc" style="margin:0 0 12px;">Shown instead of the price — encourage the patient to book.</p>
                <div class="cfg-grid">
                    <div class="cfg-field cfg-full"><label>Heading</label><input type="text" name="<?= CFG_OPTION ?>[imp_no_price_title]" value="<?= esc_attr( $s['imp_no_price_title'] ) ?>"/></div>
                    <div class="cfg-field cfg-full"><label>Body Text</label><textarea name="<?= CFG_OPTION ?>[imp_no_price_subtitle]" rows="3"><?= esc_textarea( $s['imp_no_price_subtitle'] ) ?></textarea></div>
                    <div class="cfg-field"><label>Button Text</label><input type="text" name="<?= CFG_OPTION ?>[imp_no_price_btn]" value="<?= esc_attr( $s['imp_no_price_btn'] ) ?>"/></div>
                </div>
                <p class="cfg-desc" style="margin-top:8px;">Leave button text empty to hide the button entirely.</p>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════ -->
        <!--  5b · CONSULTATION OFFER GATEKEEPER                  -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#fef9ec;color:#d97706;"><i class="fa-solid fa-gift"></i></div>
            <div>
                <h3>Consultation Offer Step <span style="font-size:11px;font-weight:400;color:#6b7280;background:#f0f0f1;padding:2px 8px;border-radius:10px;margin-left:6px;">optional</span></h3>
                <p>A bonus opt-in screen shown between the results and the booking form. Patients choose <strong>Claim</strong> or <strong>Skip</strong> — the choice is recorded as a custom field in GHL. Both paths continue to the booking form.</p>
            </div>
        </div>
        <div class="imp-sw-row" style="margin-bottom:14px;">
            <div class="imp-sw-info">
                <strong>Enable Consultation Offer Step</strong>
                <span>When on, the offer screen is shown after the results panel, before the booking form</span>
            </div>
            <label class="imp-sw">
                <input type="checkbox" id="imp_offer_enabled" name="<?= CFG_OPTION ?>[imp_offer_enabled]" value="1" <?= checked( $s['imp_offer_enabled'], '1', false ) ?> onchange="document.getElementById('imp-offer-fields').style.display=this.checked?'block':'none'"/>
                <span class="imp-sw-slider"></span>
            </label>
        </div>
        <div id="imp-offer-fields" style="display:<?= $s['imp_offer_enabled'] === '1' ? 'block' : 'none' ?>;">
            <div class="cfg-card-section" style="border-left:3px solid #f59e0b;">
                <div class="cfg-grid">
                    <div class="cfg-field"><label>Badge Text <span style="font-weight:400;color:#9ca3af;">shown above heading</span></label><input type="text" name="<?= CFG_OPTION ?>[imp_offer_badge]" value="<?= esc_attr( $s['imp_offer_badge'] ) ?>" placeholder="Limited Time Offer"/></div>
                    <div class="cfg-field cfg-full"><label>Heading</label><input type="text" name="<?= CFG_OPTION ?>[imp_offer_heading]" value="<?= esc_attr( $s['imp_offer_heading'] ) ?>"/></div>
                    <div class="cfg-field cfg-full"><label>Sub-text</label><textarea name="<?= CFG_OPTION ?>[imp_offer_subtext]" rows="2"><?= esc_textarea( $s['imp_offer_subtext'] ) ?></textarea></div>
                    <div class="cfg-field cfg-full">
                        <label>Bullet Points <span style="font-weight:400;color:#9ca3af;">one per line</span></label>
                        <textarea name="<?= CFG_OPTION ?>[imp_offer_bullets]" rows="4" placeholder="Free consultation&#10;Free 3D imaging scan&#10;Personalised treatment plan"><?= esc_textarea( $s['imp_offer_bullets'] ) ?></textarea>
                    </div>
                    <div class="cfg-field"><label>Claim Button Text</label><input type="text" name="<?= CFG_OPTION ?>[imp_offer_claim_btn]" value="<?= esc_attr( $s['imp_offer_claim_btn'] ) ?>"/></div>
                    <div class="cfg-field"><label>Skip Button Text</label><input type="text" name="<?= CFG_OPTION ?>[imp_offer_skip_btn]" value="<?= esc_attr( $s['imp_offer_skip_btn'] ) ?>"/></div>
                    <div class="cfg-field"><label>GHL Field Key <span style="font-weight:400;color:#9ca3af;">stores "claimed" or "skipped"</span></label><input type="text" name="<?= CFG_OPTION ?>[imp_offer_ghl_key]" value="<?= esc_attr( $s['imp_offer_ghl_key'] ) ?>" placeholder="consultation_offer"/></div>
                </div>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════ -->
        <!--  6 · CONSULTATION OFFER STEP                         -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#fef3c7;color:#b45309;"><i class="fa-solid fa-envelope"></i></div>
            <div>
                <h3>Lead Capture Form</h3>
                <p>The contact details form where patients enter their name, email, and phone to receive their estimate. This is the final step before results are shown.</p>
            </div>
        </div>

        <!-- Consultation positioning -->
        <div class="cfg-card-section">
            <h4>Consultation Positioning</h4>
            <p class="cfg-desc" style="margin:0 0 14px;">How should the consultation be presented to the patient? This sets the tone for the title and subtitle below.</p>
            <?php $ct = $s['imp_consult_type'] ?? 'free'; ?>
            <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:18px;">
                <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:10px 12px;border:2px solid <?= $ct==='free' ? '#2271b1' : '#e5e7eb' ?>;border-radius:8px;background:<?= $ct==='free' ? '#eff6ff' : '#fff' ?>;">
                    <input type="radio" name="<?= CFG_OPTION ?>[imp_consult_type]" value="free" <?= checked('free',$ct,false) ?> style="margin-top:2px;accent-color:#2271b1;" onchange="impConsultTypeChange(this)"/>
                    <div><strong style="font-size:13px;">Complimentary implant consultation</strong><br><span style="font-size:12px;color:#6b7280;">Free consultation — no cost to the patient.</span></div>
                </label>
                <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:10px 12px;border:2px solid <?= $ct==='paid_cbct' ? '#2271b1' : '#e5e7eb' ?>;border-radius:8px;background:<?= $ct==='paid_cbct' ? '#eff6ff' : '#fff' ?>;">
                    <input type="radio" name="<?= CFG_OPTION ?>[imp_consult_type]" value="paid_cbct" <?= checked('paid_cbct',$ct,false) ?> style="margin-top:2px;accent-color:#2271b1;" onchange="impConsultTypeChange(this)"/>
                    <div><strong style="font-size:13px;">Complimentary consultation + paid CBCT</strong><br><span style="font-size:12px;color:#6b7280;">Consult is free; 3D imaging (CBCT) is a separate paid item.</span></div>
                </label>
                <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:10px 12px;border:2px solid <?= $ct==='paid_credited' ? '#2271b1' : '#e5e7eb' ?>;border-radius:8px;background:<?= $ct==='paid_credited' ? '#eff6ff' : '#fff' ?>;">
                    <input type="radio" name="<?= CFG_OPTION ?>[imp_consult_type]" value="paid_credited" <?= checked('paid_credited',$ct,false) ?> style="margin-top:2px;accent-color:#2271b1;" onchange="impConsultTypeChange(this)"/>
                    <div><strong style="font-size:13px;">Paid consultation (credited if proceeding)</strong><br><span style="font-size:12px;color:#6b7280;">There is a consultation fee, but it is applied as a credit toward treatment.</span></div>
                </label>
            </div>
            <div class="cfg-grid">
                <div class="cfg-field"><label>Title</label><input type="text" id="imp_contact_title" name="<?= CFG_OPTION ?>[imp_contact_title]" value="<?= esc_attr( $s['imp_contact_title'] ) ?>"/></div>
                <div class="cfg-field cfg-full"><label>Subtitle</label><textarea id="imp_contact_subtitle" name="<?= CFG_OPTION ?>[imp_contact_subtitle]"><?= esc_textarea( $s['imp_contact_subtitle'] ) ?></textarea></div>
                <div class="cfg-field"><label>Submit Button Text</label><input type="text" name="<?= CFG_OPTION ?>[imp_contact_btn]" value="<?= esc_attr( $s['imp_contact_btn'] ) ?>"/></div>
                <div class="cfg-field">
                    <label>Redirect URL after submit <span style="font-weight:400;color:#9ca3af;">— optional</span></label>
                    <input type="url" name="<?= CFG_OPTION ?>[imp_contact_btn_url]" value="<?= esc_attr( $s['imp_contact_btn_url'] ) ?>" placeholder="https://… (overrides global Success URL)"/>
                    <span class="cfg-desc">Where to send the patient after they submit their details. Overrides the global Success Redirect URL for this step only.</span>
                </div>
                <!-- ── Optional toggle-controlled blocks ── -->
                <div class="cfg-field cfg-full" style="margin-top:6px;padding:12px 14px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                        <input type="checkbox" name="<?= CFG_OPTION ?>[imp_contact_progress_show]" value="1" <?= checked( $s['imp_contact_progress_show'], '1', false ) ?>/>
                        Show "Last step" progress badge
                    </label>
                    <p class="cfg-desc" style="margin:0 0 6px;">Off by default. A small pill above the heading that signals the user has reached the final step — e.g. <em>Last step ✓</em>.</p>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_contact_progress_text]" value="<?= esc_attr( $s['imp_contact_progress_text'] ) ?>" placeholder="Last step ✓"/>
                </div>
                <div class="cfg-field cfg-full" style="margin-top:4px;padding:12px 14px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                        <input type="checkbox" name="<?= CFG_OPTION ?>[imp_contact_consent_show]" value="1" <?= checked( $s['imp_contact_consent_show'], '1', false ) ?>/>
                        Show consent / privacy line
                    </label>
                    <p class="cfg-desc" style="margin:0 0 6px;">Off by default. Compliance microcopy under the submit button (CASL / GDPR). Plain text — line breaks become real line breaks.</p>
                    <textarea name="<?= CFG_OPTION ?>[imp_contact_consent_text]" rows="3" placeholder="🔒 Your information is private and never sold. By continuing, you agree to receive your estimate and related messages by text and email. Reply STOP anytime."><?= esc_textarea( $s['imp_contact_consent_text'] ) ?></textarea>
                </div>
                <div class="cfg-field cfg-full" style="margin-top:4px;padding:12px 14px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;margin-bottom:6px;">
                        <input type="checkbox" name="<?= CFG_OPTION ?>[imp_contact_trust_show]" value="1" <?= checked( $s['imp_contact_trust_show'], '1', false ) ?>/>
                        Show trust strip under the form
                    </label>
                    <p class="cfg-desc" style="margin:0 0 6px;">Off by default. One line + optional quote under the form — e.g. <em>★ 5.0 · 90+ Google reviews</em> with a short testimonial.</p>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_contact_trust_text]" value="<?= esc_attr( $s['imp_contact_trust_text'] ) ?>" placeholder="★ 5.0 · 90+ Google reviews" style="margin-bottom:6px;"/>
                    <input type="text" name="<?= CFG_OPTION ?>[imp_contact_trust_quote]" value="<?= esc_attr( $s['imp_contact_trust_quote'] ) ?>" placeholder='"Honest explanations without pressure." — The Mill Street team'/>
                </div>
            </div>

            <div class="cfg-card-section" style="margin-top:14px;">
                <h4>Secondary Button <span style="font-weight:400;color:#6b7280;font-size:12px;">— optional link shown below the form</span></h4>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 12px;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:12px;">
                    <div><div style="font-size:13px;font-weight:600;">Show secondary button</div><div style="font-size:12px;color:#6b7280;margin-top:2px;">Displays an outline button below the submit button (e.g. "Call Instead")</div></div>
                    <label class="imp-sw" style="flex-shrink:0;">
                        <input type="checkbox" name="<?= CFG_OPTION ?>[imp_contact_btn2_enabled]" value="1" <?= checked( $s['imp_contact_btn2_enabled'], '1', false ) ?>/>
                        <span class="imp-sw-slider"></span>
                    </label>
                </div>
                <div class="cfg-grid">
                    <div class="cfg-field"><label>Label</label><input type="text" name="<?= CFG_OPTION ?>[imp_contact_btn2_label]" value="<?= esc_attr( $s['imp_contact_btn2_label'] ) ?>" placeholder="Call Instead"/></div>
                    <div class="cfg-field"><label>URL</label><input type="url" name="<?= CFG_OPTION ?>[imp_contact_btn2_url]" value="<?= esc_attr( $s['imp_contact_btn2_url'] ) ?>" placeholder="tel:+1… or https://…"/></div>
                </div>
            </div>
        </div>

        <!-- Financing -->
        <div class="cfg-card-section">
            <h4>Financing / Payment Options</h4>
            <p class="cfg-desc" style="margin:0 0 14px;">Should the estimator mention that monthly payment options may be available?</p>
            <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 14px;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:12px;">
                <div>
                    <div style="font-size:13px;font-weight:600;color:#1d2327;">Show financing note on result screen</div>
                    <div style="font-size:12px;color:#6b7280;margin-top:2px;">Appears as a banner below the price card when enabled</div>
                </div>
                <label class="imp-sw" style="flex-shrink:0;">
                    <input type="checkbox" name="<?= CFG_OPTION ?>[imp_show_financing]" value="1" <?= checked( $s['imp_show_financing'], '1', false ) ?>/>
                    <span class="imp-sw-slider"></span>
                </label>
            </div>
            <div class="cfg-field cfg-full">
                <label>Financing Note Text</label>
                <input type="text" name="<?= CFG_OPTION ?>[imp_financing_text]" value="<?= esc_attr( $s['imp_financing_text'] ) ?>" placeholder="Flexible financing available — ask us about monthly payment plans."/>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════ -->
        <!--  7 · DISCLAIMER                                      -->
        <!-- ════════════════════════════════════════════════════ -->
        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#fef2f2;color:#dc2626;"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div>
                <h3>Disclaimer</h3>
                <p>Shown in small text below the estimate on the results screen</p>
            </div>
        </div>

        <div class="cfg-card-section">
            <div class="cfg-field cfg-full">
                <textarea name="<?= CFG_OPTION ?>[imp_disclaimer]"><?= esc_textarea( $s['imp_disclaimer'] ) ?></textarea>
                <span class="cfg-desc">Protects against patients holding you to the estimate price.</span>
            </div>
        </div>

        <script>
        function impTogglePath(hdr) {
            hdr.classList.toggle('open');
            var body = hdr.nextElementSibling;
            body.classList.toggle('open');
        }

        /* ── Includes lists ── */
        function impRemoveIncRow(btn) { btn.closest('.imp-inc-row').remove(); }
        function impAddIncRow(listId, opt, chkName, lblName) {
            var list = document.getElementById(listId);
            var idx  = list.querySelectorAll('.imp-inc-row').length;
            var row  = document.createElement('div');
            row.className = 'imp-inc-row';
            row.style.cssText = 'display:flex;align-items:center;gap:8px;';
            row.innerHTML = '<label style="display:flex;align-items:center;gap:6px;cursor:pointer;flex:1;min-width:0;">'
                + '<input type="checkbox" name="' + opt + '[' + chkName + '][' + idx + ']" value="1" checked style="width:15px;height:15px;flex-shrink:0;"/>'
                + '<input type="text" name="' + opt + '[' + lblName + '][' + idx + ']" placeholder="Item label" style="flex:1;min-width:0;border:1px solid #ddd;border-radius:5px;padding:5px 8px;font-size:13px;"/>'
                + '</label>'
                + '<button type="button" onclick="impRemoveIncRow(this)" style="flex-shrink:0;width:24px;height:24px;display:flex;align-items:center;justify-content:center;background:none;border:1px solid #ddd;border-radius:4px;cursor:pointer;color:#9ca3af;">&times;</button>';
            list.appendChild(row);
            row.querySelector('input[type=text]').focus();
        }

        /* ── Result sections ── */
        function impRemoveSection(btn) { btn.closest('.imp-sec-block').remove(); }
        function impAddSecItem(btn) {
            var block  = btn.closest('.imp-sec-block');
            var items  = block.querySelector('.imp-sec-items');
            var si     = Array.from(document.querySelectorAll('.imp-sec-block')).indexOf(block);
            var row    = document.createElement('div');
            row.className = 'imp-sec-item-row';
            row.style.cssText = 'display:flex;align-items:center;gap:6px;';
            row.innerHTML = '<span style="color:#9ca3af;font-size:14px;">&#9675;</span>'
                + '<input type="text" name="<?= CFG_OPTION ?>[imp_result_sections_items][' + si + '][]" placeholder="Bullet text" style="flex:1;border:1px solid #ddd;border-radius:5px;padding:5px 8px;font-size:13px;"/>'
                + '<button type="button" onclick="impRemoveSecItem(this)" style="width:22px;height:22px;display:flex;align-items:center;justify-content:center;background:none;border:1px solid #ddd;border-radius:4px;cursor:pointer;color:#9ca3af;">&times;</button>';
            items.appendChild(row);
            row.querySelector('input').focus();
        }
        function impRemoveSecItem(btn) { btn.closest('.imp-sec-item-row').remove(); }
        function impAddSection() {
            var editor = document.getElementById('imp-sections-editor');
            var si     = editor.querySelectorAll('.imp-sec-block').length;
            var block  = document.createElement('div');
            block.className = 'imp-sec-block';
            block.style.cssText = 'border:1px solid #e5e7eb;border-radius:8px;padding:14px;';
            block.innerHTML = '<div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">'
                + '<input type="text" name="<?= CFG_OPTION ?>[imp_result_sections_title][' + si + ']" placeholder="Section title" style="flex:1;border:1px solid #ddd;border-radius:5px;padding:6px 10px;font-size:13px;font-weight:600;"/>'
                + '<button type="button" onclick="impRemoveSection(this)" style="width:28px;height:28px;display:flex;align-items:center;justify-content:center;background:none;border:1px solid #ddd;border-radius:4px;cursor:pointer;color:#9ca3af;flex-shrink:0;">&times;</button>'
                + '</div>'
                + '<div class="imp-sec-items" style="display:flex;flex-direction:column;gap:6px;margin-bottom:8px;"></div>'
                + '<button type="button" onclick="impAddSecItem(this)" style="font-size:12px;padding:4px 10px;border:1px dashed #9ca3af;border-radius:5px;background:none;color:#6b7280;cursor:pointer;">+ Add bullet</button>';
            editor.appendChild(block);
            block.querySelector('input').focus();
        }

        /* ── Graft display radio highlight ── */
        function impGraftStyleUpdate(radio) {
            radio.closest('.cfg-card-section').querySelectorAll('label').forEach(function(lbl) {
                var sel = lbl.querySelector('input[type=radio]').checked;
                lbl.style.borderColor = sel ? '#3b82f6' : '#e5e7eb';
                lbl.style.background  = sel ? '#eff6ff' : '#fff';
            });
        }

        /* ── Consultation type radio highlight + prefill ── */
        var _consultCopy = {
            free:         {title: 'Book Your Free Consultation',         sub: "Enter your details and we'll reach out to confirm your complimentary implant consultation."},
            paid_cbct:    {title: 'Book Your Consultation',              sub: "Enter your details and we'll be in touch to schedule your consultation. Note: 3D imaging (CBCT) is a separate paid item at your appointment."},
            paid_credited:{title: 'Book Your Consultation',              sub: "Enter your details and we'll reach out to confirm your appointment. Your consultation fee is applied as a credit toward your treatment if you proceed."}
        };
        function impConsultTypeChange(radio) {
            radio.closest('.cfg-card-section').querySelectorAll('label').forEach(function(lbl) {
                var inp = lbl.querySelector('input[type=radio]');
                if (!inp) return;
                var sel = inp.checked;
                lbl.style.borderColor = sel ? '#2271b1' : '#e5e7eb';
                lbl.style.background  = sel ? '#eff6ff' : '#fff';
            });
            var copy = _consultCopy[radio.value];
            if (copy) {
                var t = document.getElementById('imp_contact_title');
                var s = document.getElementById('imp_contact_subtitle');
                if (t && !t._userEdited) t.value = copy.title;
                if (s && !s._userEdited) s.value = copy.sub;
            }
        }
        // Mark fields as user-edited once they type manually
        ['imp_contact_title','imp_contact_subtitle'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('input', function(){ el._userEdited = true; });
        });
        </script>
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ═══ SETUP GUIDE TAB ═══ -->
    <div id="cfg-guide" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Setup Guide</h2>
            <p>Step-by-step instructions to connect and configure the plugin.</p>
        </div>
        <style>
        .og-wrap{max-width:860px;}
        .og-phase{display:flex;align-items:center;gap:12px;margin:32px 0 16px;padding-bottom:10px;border-bottom:2px solid #2271b1;}
        .og-phase:first-of-type{margin-top:0;}
        .og-phase-badge{background:#2271b1;color:#fff;font-weight:700;font-size:11px;letter-spacing:.08em;text-transform:uppercase;padding:4px 10px;border-radius:20px;white-space:nowrap;}
        .og-phase-title{font-size:16px;font-weight:700;color:#1d2327;margin:0;}
        .og-phase-sub{font-size:12px;color:#646970;margin:2px 0 0;}
        .og-step{display:flex;gap:14px;align-items:flex-start;padding:16px 0;border-bottom:1px solid #f0f0f1;}
        .og-step:last-child{border-bottom:none;}
        .og-num{flex-shrink:0;width:30px;height:30px;border-radius:50%;background:#2271b1;color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;margin-top:1px;}
        .og-body{flex:1;min-width:0;}
        .og-body h3{margin:0 0 5px;font-size:13.5px;font-weight:700;color:#1d2327;}
        .og-body p{margin:0 0 8px;font-size:13px;color:#3c434a;line-height:1.6;}
        .og-body p:last-child{margin-bottom:0;}
        .og-body ul{margin:6px 0 8px 18px;padding:0;font-size:13px;color:#3c434a;line-height:1.75;}
        .og-body ul:last-child{margin-bottom:0;}
        .og-code{display:inline-block;background:#f0f0f0;border:1px solid #ddd;border-radius:3px;padding:1px 6px;font-family:monospace;font-size:12px;color:#1d2327;}
        .og-tip{background:#fff8e1;border-left:4px solid #f0b429;padding:10px 14px;font-size:12.5px;color:#3c434a;border-radius:0 4px 4px 0;margin-top:10px;line-height:1.6;}
        .og-warn{background:#fef2f2;border-left:4px solid #ef4444;padding:10px 14px;font-size:12.5px;color:#3c434a;border-radius:0 4px 4px 0;margin-top:10px;line-height:1.6;}
        .og-table{width:100%;border-collapse:collapse;font-size:12.5px;margin:10px 0 4px;}
        .og-table th{background:#f0f6fc;padding:7px 11px;text-align:left;border:1px solid #dde3e9;font-weight:700;color:#1d2327;}
        .og-table td{padding:6px 11px;border:1px solid #e5e5e5;color:#3c434a;vertical-align:top;line-height:1.55;}
        .og-table tr:nth-child(even) td{background:#fafafa;}
        .og-tag{display:inline-block;background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;font-size:11.5px;font-weight:600;padding:2px 8px;border-radius:4px;font-family:monospace;}
        .og-field{display:inline-block;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-size:11.5px;font-weight:600;padding:2px 8px;border-radius:4px;font-family:monospace;}
        .og-checklist{list-style:none;margin:8px 0 0;padding:0;}
        .og-checklist li{display:flex;align-items:flex-start;gap:8px;font-size:13px;color:#3c434a;line-height:1.6;margin-bottom:5px;}
        .og-checklist li::before{content:"☐";font-size:15px;line-height:1.2;color:#9ca3af;flex-shrink:0;}
        .og-section-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#9ca3af;margin:16px 0 6px;}
        .og-code-block{position:relative;background:#1e1e2e;border-radius:6px;padding:14px 16px;margin:10px 0 4px;overflow-x:auto;}
        .og-code-block pre{margin:0;font-family:monospace;font-size:11.5px;color:#cdd6f4;line-height:1.65;white-space:pre;tab-size:2;}
        .og-copy-btn{position:absolute;top:8px;right:8px;background:#313244;border:none;color:#cdd6f4;font-size:11px;font-weight:600;padding:4px 10px;border-radius:4px;cursor:pointer;transition:background .15s;}
        .og-copy-btn:hover{background:#45475a;}
        .og-copy-btn.copied{background:#a6e3a1;color:#1e1e2e;}
        </style>
        <div class="cfg-panel-body">
        <div class="og-wrap">

        <p style="font-size:13px;color:#3c434a;line-height:1.65;margin:0 0 24px;padding:14px 16px;background:#f0f6fc;border-radius:6px;border-left:4px solid #2271b1;">
            This checklist walks you through everything needed to connect the implant estimator to GoHighLevel — from API keys through to live workflow testing. Complete the steps in order the first time you set up a new sub-account.
        </p>

        <!-- ═══ PHASE 1 — API CONNECTION ═══ -->
        <div class="og-phase">
            <span class="og-phase-badge">Phase 1</span>
            <div><p class="og-phase-title">Connect the Plugin to GHL</p><p class="og-phase-sub">One-time setup per sub-account — takes about 5 minutes</p></div>
        </div>

        <div class="og-step">
            <div class="og-num">1</div>
            <div class="og-body">
                <h3>Create a Private Integration API Key</h3>
                <p>In GHL go to <strong>Settings → Integrations → Private Integrations</strong> and click <strong>+ Add Integration</strong>.</p>
                <ul>
                    <li>Name it anything — e.g. <em>WordPress Implant Estimator</em></li>
                    <li>Select <strong>Location level</strong></li>
                    <li>Enable scope: <strong>Contacts — Read &amp; Write</strong></li>
                </ul>
                <p>Copy the <strong>Bearer Token</strong> and paste it into <em>API Key / Bearer Token</em> on the <strong>⚡ GHL + Security</strong> tab.</p>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">2</div>
            <div class="og-body">
                <h3>Find Your Location ID</h3>
                <p>Go to <strong>Settings → Business Profile</strong> and scroll to the <strong>Location ID</strong> field (looks like <code class="og-code">AbCdEfGhIj123456</code>). Paste it into the <em>Location ID</em> field on the <strong>⚡ GHL + Security</strong> tab.</p>
                <div class="og-tip"><strong>Tip:</strong> The Location ID is also in your GHL browser URL — it's the string after <code class="og-code">/location/</code> in the address bar.</div>
            </div>
        </div>

        <!-- ═══ PHASE 2 — CUSTOM FIELDS ═══ -->
        <div class="og-phase">
            <span class="og-phase-badge">Phase 2</span>
            <div><p class="og-phase-title">Create Custom Fields in GHL</p><p class="og-phase-sub">Settings → Custom Fields → Contacts — all fields are type <strong>Text</strong></p></div>
        </div>

        <div class="og-step">
            <div class="og-num">3</div>
            <div class="og-body">
                <h3>UTM Tracking Fields</h3>
                <p>These capture Google Ads custom ValueTrack parameters from the URL and are sent on every form submission. Create one <strong>Text</strong> field for each — the field key must match exactly (all lowercase):</p>
                <table class="og-table">
                    <tr><th>Field Key (exact)</th><th>Suggested Label</th><th>Google Ads ValueTrack param</th></tr>
                    <tr><td><span class="og-field">utmcampaign_custom</span></td><td>UTM Campaign</td><td><code class="og-code">UTMCampaign_Custom={campaignid}</code></td></tr>
                    <tr><td><span class="og-field">utmmedium_custom</span></td><td>UTM Medium</td><td><code class="og-code">UTMmedium_custom={adgroupid}</code></td></tr>
                    <tr><td><span class="og-field">utmcontent_custom</span></td><td>UTM Content</td><td><code class="og-code">UTMContent_custom={adgroupname}</code></td></tr>
                    <tr><td><span class="og-field">utmkeyword_custom</span></td><td>UTM Keyword</td><td><code class="og-code">UTMKeyword_custom={keyword}</code></td></tr>
                    <tr><td><span class="og-field">utmterm_custom</span></td><td>UTM Term</td><td><code class="og-code">UTMTerm_custom={matchtype}</code></td></tr>
                    <tr><td><span class="og-field">gclid_custom</span></td><td>GCLID</td><td><code class="og-code">GCLID_custom={gclid}</code></td></tr>
                </table>
                <div class="og-tip"><strong>Why this matters:</strong> These fields let you see exactly which campaign, ad, and keyword produced each lead — and import offline conversions back into Google Ads via the <code class="og-code">gclid_custom</code> value.</div>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">4</div>
            <div class="og-body">
                <h3>Install the UTM Tracking Script</h3>
                <p>This script captures Google Ads custom ValueTrack parameters from the URL and carries them across every page in the session. It reads the params <strong>case-insensitively</strong> — so <code class="og-code">UTMCampaign_Custom</code>, <code class="og-code">UTMCampaign_custom</code>, or <code class="og-code">utmcampaign_custom</code> all work. It uses a <strong>capture-phase click interceptor</strong> so params are appended at the moment of every click — including Elementor buttons that re-render dynamically. Paste it into <strong>Appearance → Theme File Editor → footer.php</strong> just before <code class="og-code">&lt;/body&gt;</code>, or use a plugin like <em>Insert Headers and Footers</em>.</p>
                <p><strong>Your Google Ads final URL template should look like:</strong><br><code class="og-code">{lpurl}?UTMCampaign_Custom={campaignid}&amp;UTMmedium_custom={adgroupid}&amp;UTMContent_custom={adgroupname}&amp;UTMKeyword_custom={keyword}&amp;UTMTerm_custom={matchtype}&amp;GCLID_custom={gclid}</code></p>
                <div class="og-code-block">
                    <button class="og-copy-btn" onclick="(function(b){var t=b.parentElement.querySelector('pre').innerText;navigator.clipboard.writeText(t).then(function(){b.textContent='Copied!';b.classList.add('copied');setTimeout(function(){b.textContent='Copy';b.classList.remove('copied');},2000);})})(this)">Copy</button>
                    <pre>&lt;script&gt;
(function () {
  /* Canonical lowercase keys — matches GHL field keys exactly */
  var CUSTOM_KEYS = [
    'utmcampaign_custom', 'utmmedium_custom', 'utmcontent_custom',
    'utmkeyword_custom',  'utmterm_custom',    'gclid_custom'
  ];
  var STORAGE_KEY = 'scad_tracking_params';

  /* 1. Capture — case-insensitive so any capitalisation from Google Ads works */
  var current = {};
  try {
    new URLSearchParams(window.location.search).forEach(function (v, k) {
      var lk = k.toLowerCase();
      if (CUSTOM_KEYS.indexOf(lk) !== -1 &amp;&amp; v) current[lk] = v;
    });
  } catch (e) {}
  var stored = {};
  try { stored = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}'); } catch (e) {}
  var merged = Object.assign({}, stored, current);
  try { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(merged)); } catch (e) {}

  /* 2. Append stored params to a same-domain URL */
  function addUTMs(url) {
    var data = {};
    try { data = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}'); } catch (e) {}
    if (!CUSTOM_KEYS.some(function (k) { return data[k]; })) return url;
    try {
      var u = new URL(url, window.location.href);
      if (u.hostname !== window.location.hostname) return url;
      /* Strip any case-variant of the custom params Elementor may have injected */
      var toDel = [];
      u.searchParams.forEach(function (v, k) {
        if (CUSTOM_KEYS.indexOf(k.toLowerCase()) !== -1) toDel.push(k);
      });
      toDel.forEach(function (k) { u.searchParams.delete(k); });
      /* Add canonical lowercase custom params */
      if (!CUSTOM_KEYS.some(function (k) { return u.searchParams.has(k); })) {
        CUSTOM_KEYS.forEach(function (k) { if (data[k]) u.searchParams.set(k, data[k]); });
      }
      return u.toString();
    } catch (e) { return url; }
  }

  /* 3. Capture-phase click handler — fires BEFORE Elementor's own handlers */
  document.addEventListener('click', function (e) {
    var el = e.target;
    while (el &amp;&amp; el.tagName !== 'A') el = el.parentElement;
    if (!el) return;
    var raw = el.getAttribute('href');
    if (!raw || /^(#|tel:|mailto:|javascript:)/i.test(raw)) return;
    var decorated = addUTMs(el.href);
    if (decorated !== el.href) el.href = decorated;
  }, true);

  /* 4. Patch programmatic navigation */
  try {
    var _assign  = window.location.assign.bind(window.location);
    var _replace = window.location.replace.bind(window.location);
    window.location.assign  = function (u) { _assign(addUTMs(u)); };
    window.location.replace = function (u) { _replace(addUTMs(u)); };
  } catch (e) {}

  /* 5. Pre-decorate for right-click / hover */
  function decorateLink(a) {
    var raw = a.getAttribute('href');
    if (!raw || a._utmDone || /^(#|tel:|mailto:|javascript:)/i.test(raw)) return;
    var decorated = addUTMs(a.href);
    if (decorated !== a.href) { a.href = decorated; a._utmDone = true; }
  }
  function decorateAll() { document.querySelectorAll('a[href]').forEach(decorateLink); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', decorateAll);
  else decorateAll();
  window.addEventListener('load', decorateAll);
  if (window.MutationObserver) {
    new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        if (m.type === 'attributes' &amp;&amp; m.target.tagName === 'A') {
          m.target._utmDone = false; decorateLink(m.target);
        }
        m.addedNodes.forEach(function (n) {
          if (n.nodeType !== 1) return;
          if (n.tagName === 'A') decorateLink(n);
          else if (n.querySelectorAll) n.querySelectorAll('a[href]').forEach(decorateLink);
        });
      });
    }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['href'] });
  }
})();
&lt;/script&gt;</pre>
                </div>
                <div class="og-tip"><strong>How it works:</strong> When a visitor lands on any page with UTM params (e.g. from a Google Ad), the script saves those params to <code class="og-code">sessionStorage</code>. Every internal link they click — including Elementor buttons — will automatically carry those params to the destination page, where the forms will pick them up and send them to GHL.</div>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">5</div>
            <div class="og-body">
                <h3>Contact Form Fields</h3>
                <p>Sent on every contact form submission. Create these as Text fields in GHL.</p>
                <table class="og-table">
                    <tr><th>Field Key (exact)</th><th>Suggested Label</th><th>Example value</th></tr>
                    <tr><td><span class="og-field">treatment_type</span></td><td>Treatment Type</td><td><em>Invisalign</em>, <em>Implants</em>, <em>General</em> — set by the treatment dropdown on the form</td></tr>
                    <tr><td><span class="og-field">patient_type</span></td><td>Patient Type</td><td><em>New patient</em> or <em>Existing patient</em> — set by the bubble select on the form</td></tr>
                </table>
                <div class="og-tip"><strong>Note:</strong> The treatment dropdown options are fully configurable in the Contact Form settings tab. The value sent to GHL is exactly the option label the patient selected.</div>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">6</div>
            <div class="og-body">
                <h3>Aligner / Invisalign Form Fields</h3>
                <p>Sent on every aligner quiz submission. These capture the patient's quiz answers and treatment type.</p>
                <table class="og-table">
                    <tr><th>Field Key (exact)</th><th>Suggested Label</th><th>Example value</th></tr>
                    <tr><td><span class="og-field">treatment_type</span></td><td>Treatment Type</td><td><em>Invisalign</em> — always set automatically</td></tr>
                    <tr><td><span class="og-field">prev_orthodontic</span></td><td>Previous Orthodontic Treatment</td><td><em>yes</em> or <em>no</em></td></tr>
                    <tr><td><span class="og-field">dental_work</span></td><td>Existing Dental Work</td><td><em>yes</em> or <em>no</em></td></tr>
                    <tr><td><span class="og-field">teeth_alignment</span></td><td>Teeth Alignment</td><td><em>Very crowded</em>, <em>Slightly crowded</em>, etc.</td></tr>
                    <tr><td><span class="og-field">bite_issues</span></td><td>Bite Issues</td><td><em>Overbite</em>, <em>Underbite</em>, <em>None of the above</em>, etc.</td></tr>
                </table>
                <div class="og-tip"><strong>Note:</strong> The aligner quiz steps are fully customizable in the Aligner Form settings tab — field keys match whatever you set in the <em>Field Key</em> input for each step. Only steps with a non-empty answer are sent.</div>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">7</div>
            <div class="og-body">
                <h3>Implant Estimator Answer Fields</h3>
                <p>These capture what the patient selected during the quiz. Each answer is stored in its own field so you can filter and segment in GHL.</p>
                <table class="og-table">
                    <tr><th>Field Key (exact)</th><th>Suggested Label</th><th>Example value</th></tr>
                    <tr><td><span class="og-field">implant_flow</span></td><td>Implant Path</td><td><em>single</em>, <em>multiple</em>, or <em>fullarch</em></td></tr>
                    <tr><td><span class="og-field">implant_toothLocation</span></td><td>Tooth Location</td><td><em>front</em> or <em>back</em></td></tr>
                    <tr><td><span class="og-field">implant_boneGraft</span></td><td>Bone Graft Needed</td><td><em>yes</em>, <em>no</em>, or <em>not-sure</em></td></tr>
                    <tr><td><span class="og-field">implant_teethCount</span></td><td>Teeth Count</td><td><em>2</em>, <em>3</em> … <em>7</em></td></tr>
                    <tr><td><span class="og-field">implant_archSelection</span></td><td>Arch Selection</td><td><em>upper</em>, <em>lower</em>, or <em>both</em></td></tr>
                    <tr><td><span class="og-field">implant_insurance</span></td><td>Has Dental Insurance</td><td><em>yes</em> or <em>no</em></td></tr>
                    <tr><td><span class="og-field">implant_range</span></td><td>Estimated Price Range</td><td><em>9,750 – 13,500</em> (number-only, no currency or suffix — for clean SMS / email use)</td></tr>
                </table>
                <div class="og-tip"><strong>Note:</strong> Field keys are prefixed with <code class="og-code">implant_</code> followed by the quiz field name exactly as configured in the estimator settings. Only fields with a non-empty answer are sent — blank answers are skipped. <strong>These fields are created automatically on the first form submission</strong> — no manual setup needed.</div>
            </div>
        </div>

        <!-- ═══ PHASE 3 — TAGS ═══ -->
        <div class="og-phase">
            <span class="og-phase-badge">Phase 3</span>
            <div><p class="og-phase-title">Understand the Tags the Plugin Sends</p><p class="og-phase-sub">Tags are applied automatically on every submission — use them as workflow triggers</p></div>
        </div>

        <div class="og-step">
            <div class="og-num">8</div>
            <div class="og-body">
                <h3>Tags Applied per Form</h3>
                <p>Every submission adds tags to the contact in GHL. No setup needed — they are applied automatically. Here is the full list:</p>
                <div class="og-section-label">Contact Form</div>
                <ul>
                    <li><span class="og-tag">website-contact-form</span> — every contact form submission</li>
                </ul>
                <div class="og-section-label">Aligner / Invisalign Form</div>
                <ul>
                    <li><span class="og-tag">invisalign-estimate</span> — every aligner submission</li>
                </ul>
                <div class="og-section-label">Implant Estimator</div>
                <ul>
                    <li><span class="og-tag">implant-estimate</span> — every implant lead</li>
                </ul>
                <div class="og-tip"><strong>Tip:</strong> Use <em>Contact Tag Added</em> as your workflow trigger (not <em>Contact Created</em>). This fires even when an existing patient re-submits — and <span class="og-tag">invisalign-estimate</span> is the cleanest trigger for the aligner workflow.</div>
            </div>
        </div>

        <!-- ═══ PHASE 4 — WORKFLOWS ═══ -->
        <div class="og-phase">
            <span class="og-phase-badge">Phase 4</span>
            <div><p class="og-phase-title">Build Workflows in GHL</p><p class="og-phase-sub">Automation → Workflows → + New Workflow</p></div>
        </div>

        <div class="og-step">
            <div class="og-num">9</div>
            <div class="og-body">
                <h3>Workflow 1 — Implant Lead Follow-Up</h3>
                <p><strong>Trigger:</strong> Contact Tag Added → tag equals <span class="og-tag">implant-estimate</span></p>
                <p>Recommended actions in order:</p>
                <ul>
                    <li><strong>Wait 0 min</strong> → Send SMS: <em>"Hi [First Name], thanks for using our implant cost estimator! Your estimated range is [Custom Value: implant_range]. We'd love to get you in for a free consultation — reply YES to book."</em></li>
                    <li><strong>Wait 5 min</strong> → Send Email: personalised implant follow-up with their range and a booking link</li>
                    <li><strong>Wait 1 day</strong> → Internal notification to assign to a team member for manual follow-up</li>
                    <li><strong>Add to Pipeline:</strong> Pipeline = <em>Implant Leads</em>, Stage = <em>Estimator Completed</em></li>
                    <li><strong>Assign User</strong> to the appropriate team member or round-robin</li>
                </ul>
                <div class="og-tip"><strong>Personalisation tip:</strong> Use GHL custom value syntax <code class="og-code">{{contact.implant_range}}</code> in your SMS/email body to pull in the exact price range the patient saw.</div>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">10</div>
            <div class="og-body">
                <h3>Workflow 2 — Contact Form Enquiries</h3>
                <p><strong>Trigger:</strong> Contact Tag Added → tag equals <span class="og-tag">website-contact-form</span></p>
                <ul>
                    <li>Send confirmation email: <em>"Thanks for reaching out, we'll be in touch within [X] hours."</em></li>
                    <li>Create task / assign to front desk</li>
                    <li>Add to pipeline: <em>New Leads → Contacted</em></li>
                </ul>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">11</div>
            <div class="og-body">
                <h3>Add Contacts to Your Pipeline on Every Workflow</h3>
                <p>Every workflow above should include an <strong>Add to Pipeline / Stage</strong> action so new leads don't fall through the cracks. Suggested pipeline stages:</p>
                <table class="og-table">
                    <tr><th>Stage</th><th>Who goes here</th></tr>
                    <tr><td>Estimator Completed</td><td>All implant estimator leads</td></tr>
                    <tr><td>Consultation Booked</td><td>Moved here manually or via booking trigger</td></tr>
                    <tr><td>New Enquiry</td><td>Contact form submissions</td></tr>
                </table>
            </div>
        </div>

        <!-- ═══ PHASE 5 — TEST ═══ -->
        <div class="og-phase">
            <span class="og-phase-badge">Phase 5</span>
            <div><p class="og-phase-title">Test &amp; Verify Everything</p><p class="og-phase-sub">Do this before going live</p></div>
        </div>

        <div class="og-step">
            <div class="og-num">12</div>
            <div class="og-body">
                <h3>Submit a Test Implant Lead</h3>
                <p>Go to the page with your implant estimator shortcode and append test UTM parameters to the URL using the Google Ads custom param format:</p>
                <p><code class="og-code">?UTMCampaign_Custom=test-campaign&amp;UTMmedium_custom=cpc&amp;UTMContent_custom=dental-ad-group&amp;UTMKeyword_custom=dental+implants&amp;UTMTerm_custom=broad&amp;GCLID_custom=test123</code></p>
                <p>Complete the full quiz and submit your details. Then in GHL <strong>Contacts</strong>, find your test contact and verify:</p>
                <ul class="og-checklist">
                    <li>Contact was created with correct name, email, and phone</li>
                    <li>Tag <span class="og-tag">implant-estimate</span> was applied</li>
                    <li>Custom field <span class="og-field">implant_range</span> shows the correct price range</li>
                    <li>Custom field <span class="og-field">utmcampaign_custom</span> shows <em>test-campaign</em></li>
                    <li>Custom field <span class="og-field">gclid_custom</span> shows <em>test123</em></li>
                    <li>Workflow was triggered (check the contact's <strong>Workflow History</strong> tab)</li>
                    <li>Contact was added to the correct pipeline stage</li>
                </ul>
                <div class="og-tip"><strong>Workflow not triggered?</strong> Check that the workflow is <strong>Published</strong> (not Draft), and that the trigger is set to <em>Contact Tag Added</em> — not <em>Contact Created</em> or <em>Tag Changed</em>.</div>
            </div>
        </div>

        <div class="og-step">
            <div class="og-num">13</div>
            <div class="og-body">
                <h3>Submit a Test Contact Form Lead</h3>
                <p>Append test UTM parameters to the contact form page URL using the Google Ads custom param format:</p>
                <p><code class="og-code">?UTMCampaign_Custom=test-campaign&amp;UTMmedium_custom=cpc&amp;UTMContent_custom=dental-ad-group&amp;UTMKeyword_custom=dental+implants&amp;UTMTerm_custom=broad&amp;GCLID_custom=test123</code></p>
                <p>Fill out the form with a test email and verify:</p>
                <ul class="og-checklist">
                    <li>Contact created / updated in GHL</li>
                    <li>Tag <span class="og-tag">website-contact-form</span> applied</li>
                    <li>Custom field <span class="og-field">utmcampaign_custom</span> shows <em>test-campaign</em></li>
                    <li>Custom field <span class="og-field">gclid_custom</span> shows <em>test123</em></li>
                    <li>Contact form workflow triggered</li>
                </ul>
            </div>
        </div>

        </div><!-- /og-wrap -->
        </div><!-- /cfg-panel-body -->
    </div>

    <!-- ══════════════════ GHL FIELDS PANEL ══════════════════ -->
    <div id="cfg-ghl_fields" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>GHL Custom Fields</h2>
            <p>Check, create, and organise all required custom fields in GoHighLevel.</p>
        </div>
        <div class="cfg-panel-body">

            <!-- ── Folder IDs ── -->
            <?php
            $s           = get_option( CFG_OPTION, [] ) + cfg_defaults();
            $location_id = $s['ghl_location_id'] ?? '';
            $saved_fids  = cfg_get_folder_ids( $location_id );
            $folder_names = [ 'Contact Form', 'Router', 'Invisalign Form', 'Implants Form', 'UTM Forms' ];
            ?>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px 20px;margin-bottom:22px;">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
                    <div>
                        <strong style="font-size:13px;color:#1e293b;">Folder IDs</strong>
                        <div style="margin-top:8px;font-size:11px;color:#64748b;line-height:1.9;">
                            <strong style="color:#0f172a;font-size:11.5px;">One-time setup — follow these steps in order:</strong><br>
                            <strong style="color:#2563eb;">Step 1.</strong> In GHL → Settings → Custom Fields → create 5 folders named exactly:&nbsp;
                            <code style="background:#e2e8f0;padding:1px 5px;border-radius:3px;">Contact Form</code>&nbsp;
                            <code style="background:#e2e8f0;padding:1px 5px;border-radius:3px;">Router</code>&nbsp;
                            <code style="background:#e2e8f0;padding:1px 5px;border-radius:3px;">Invisalign Form</code>&nbsp;
                            <code style="background:#e2e8f0;padding:1px 5px;border-radius:3px;">Implants Form</code>&nbsp;
                            <code style="background:#e2e8f0;padding:1px 5px;border-radius:3px;">UTM Forms</code><br>
                            <strong style="color:#2563eb;">Step 2.</strong> Click <strong>+ Create Checker Fields</strong> — 5 temporary marker fields will appear in GHL under Additional Info<br>
                            <strong style="color:#2563eb;">Step 3.</strong> In GHL, drag each checker field into its matching folder (names make it obvious)<br>
                            <strong style="color:#2563eb;">Step 4.</strong> Click <strong>Auto-detect</strong> — folder IDs are found and saved automatically<br>
                            <strong style="color:#2563eb;">Step 5.</strong> Click <strong>Move All to Folders</strong> — all fields are organised into their folders<br>
                            <strong style="color:#2563eb;">Step 6.</strong> Click <strong>Delete Checkers</strong> — temporary marker fields removed from GHL
                        </div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:6px;align-items:flex-end;">
                        <button type="button" id="cfg-create-checkers-btn" class="button button-primary" style="font-size:11px;padding:4px 14px;white-space:nowrap;" title="Creates 4 temporary marker fields in GHL — drag each to its folder, then Auto-detect">
                            &#43; Create Checker Fields
                        </button>
                        <button type="button" id="cfg-detect-folders-btn" class="button" style="font-size:11px;padding:4px 14px;white-space:nowrap;">
                            &#128269; Auto-detect
                        </button>
                        <button type="button" id="cfg-delete-checkers-btn" class="button" style="font-size:11px;padding:4px 14px;white-space:nowrap;color:#dc2626;border-color:#fca5a5;" title="Deletes the 4 temporary checker fields from GHL">
                            &#128465; Delete Checkers
                        </button>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;" id="cfg-folder-id-grid">
                    <?php foreach ( $folder_names as $fn ): $sk = str_replace( ' ', '_', strtolower( $fn ) ); ?>
                    <label style="font-size:12px;color:#374151;">
                        <?= esc_html( $fn ) ?>
                        <input type="text" id="cfg-fid-<?= esc_attr($sk) ?>" placeholder="folder ID…"
                               value="<?= esc_attr( $saved_fids[ $fn ] ?? '' ) ?>"
                               style="display:block;width:100%;margin-top:4px;font-family:monospace;font-size:11px;padding:4px 7px;border:1px solid #cbd5e1;border-radius:4px;box-sizing:border-box;">
                    </label>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top:12px;padding:10px 12px;background:#f1f5f9;border-radius:6px;font-size:11px;color:#374151;">
                    <strong>Paste GHL URL to extract ID:</strong>
                    <div style="display:flex;gap:8px;margin-top:6px;">
                        <input type="text" id="cfg-folder-url-input" placeholder="Paste GHL URL here (e.g. …?folderId=AbCdEf…)" style="flex:1;font-size:11px;padding:4px 7px;border:1px solid #cbd5e1;border-radius:4px;">
                        <select id="cfg-folder-url-target" style="font-size:11px;padding:4px 7px;border:1px solid #cbd5e1;border-radius:4px;">
                            <option value="contact_form">Contact Form</option>
                            <option value="router">Router</option>
                            <option value="invisalign_form">Invisalign Form</option>
                            <option value="implants_form">Implants Form</option>
                            <option value="utm_forms">UTM Forms</option>
                        </select>
                        <button type="button" id="cfg-folder-url-btn" class="button" style="font-size:11px;padding:3px 10px;">Extract</button>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:10px;margin-top:12px;">
                    <button type="button" id="cfg-save-folder-ids-btn" class="button button-secondary" style="font-size:12px;padding:4px 14px;">
                        &#10003; Save Folder IDs
                    </button>
                    <span id="cfg-folder-ids-status" style="font-size:11px;color:#6b7280;"></span>
                </div>
            </div>

            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:24px;">
                <button type="button" id="cfg-fields-check-btn" class="button button-primary" style="font-size:13px;padding:6px 18px;">
                    &#9654; Check Fields
                </button>
                <button type="button" id="cfg-fields-create-all-btn" class="button" style="font-size:13px;padding:6px 18px;display:none;">
                    &#43; Create All Missing
                </button>
                <button type="button" id="cfg-fields-move-btn" class="button" style="font-size:13px;padding:6px 18px;" title="Move all existing fields into their correct GHL folders (requires folder IDs saved above)">
                    &#8594; Move All to Folders
                </button>
                <button type="button" id="cfg-fix-treatment-btn" class="button" style="font-size:13px;padding:6px 18px;" title="Convert the Treatment Type field in GHL to a dropdown (SINGLE_OPTIONS) using the options configured above">
                    &#9660; Fix Treatment Type Dropdown
                </button>
                <button type="button" id="cfg-sync-treatment-btn" class="button" style="font-size:13px;padding:6px 18px;" title="Add any options from your site's Treatment Type list that are missing in GHL — without removing or changing existing GHL options">
                    &#8645; Sync Missing Options to GHL
                </button>
                <span id="cfg-fields-status" style="font-size:12px;color:#6b7280;"></span>
            </div>

            <table id="cfg-fields-table" style="width:100%;border-collapse:collapse;font-size:13px;display:none;">
                <thead>
                    <tr style="border-bottom:2px solid #e5e7eb;">
                        <th style="text-align:left;padding:8px 12px;color:#374151;font-weight:600;">Status</th>
                        <th style="text-align:left;padding:8px 12px;color:#374151;font-weight:600;">Field Name</th>
                        <th style="text-align:left;padding:8px 12px;color:#374151;font-weight:600;">Field Key</th>
                        <th style="text-align:left;padding:8px 12px;color:#374151;font-weight:600;">Form</th>
                        <th style="text-align:left;padding:8px 12px;color:#374151;font-weight:600;">Action</th>
                    </tr>
                </thead>
                <tbody id="cfg-fields-tbody"></tbody>
            </table>

            <script>
            (function(){
                var NONCE       = '<?= wp_create_nonce('cfg_fields_nonce') ?>';
                var AJAX        = '<?= admin_url('admin-ajax.php') ?>';
                var FOLDER_KEYS = ['contact_form','router','invisalign_form','implants_form','utm_forms'];
                var FOLDER_NAMES = {'contact_form':'Contact Form','router':'Router','invisalign_form':'Invisalign Form','implants_form':'Implants Form','utm_forms':'UTM Forms'};

                // ── Save folder IDs ──
                document.getElementById('cfg-save-folder-ids-btn').addEventListener('click', function(){
                    var btn = this, fst = document.getElementById('cfg-folder-ids-status');
                    btn.disabled = true;
                    fst.textContent = 'Saving…'; fst.style.color = '#6b7280';
                    var body = 'action=cfg_save_folder_ids&nonce=' + NONCE;
                    FOLDER_KEYS.forEach(function(k){
                        var val = (document.getElementById('cfg-fid-' + k) || {}).value || '';
                        body += '&folder_' + k + '=' + encodeURIComponent(val);
                    });
                    fetch(AJAX, { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: body })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        fst.textContent = res.success ? '✓ Saved' : '✗ ' + (res.data || 'Error');
                        fst.style.color  = res.success ? '#16a34a' : '#dc2626';
                    }).catch(function(){ btn.disabled=false; fst.textContent='✗ Request failed'; fst.style.color='#dc2626'; });
                });

                // ── URL extractor ──
                document.getElementById('cfg-folder-url-btn').addEventListener('click', function(){
                    var url    = document.getElementById('cfg-folder-url-input').value.trim();
                    var target = document.getElementById('cfg-folder-url-target').value;
                    var fst    = document.getElementById('cfg-folder-ids-status');
                    // Try ?folderId=X or /folderId/X or hash #folderId=X
                    var m = url.match(/[?#&/]folderId[=/]([A-Za-z0-9_-]+)/i) ||
                            url.match(/folder[_-]?id[=:/]([A-Za-z0-9_-]+)/i) ||
                            url.match(/\/([A-Za-z0-9]{15,25})(?:[/?#]|$)/);
                    if (!m) { fst.textContent = '✗ No folder ID found in URL — try copying the full URL'; fst.style.color='#dc2626'; return; }
                    var extracted = m[1];
                    var el = document.getElementById('cfg-fid-' + target);
                    if (el) { el.value = extracted; fst.textContent = '✓ Extracted: ' + extracted; fst.style.color='#16a34a'; }
                    document.getElementById('cfg-folder-url-input').value = '';
                });

                // ── Create checker fields ──
                document.getElementById('cfg-create-checkers-btn').addEventListener('click', function(){
                    var btn = this, fst = document.getElementById('cfg-folder-ids-status');
                    btn.disabled = true; fst.textContent = 'Creating checker fields…'; fst.style.color='#6b7280';
                    fetch(AJAX, { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_create_checker_fields&nonce=' + NONCE })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        if (res.success) {
                            var d = res.data;
                            fst.textContent = '✓ Created ' + d.created.length + ' checker fields in GHL. Now drag each into its folder, then click Auto-detect.';
                            fst.style.color = d.errors.length ? '#d97706' : '#16a34a';
                        } else { fst.textContent = '✗ ' + (res.data||'Error'); fst.style.color='#dc2626'; }
                    }).catch(function(){ btn.disabled=false; fst.textContent='✗ Request failed'; fst.style.color='#dc2626'; });
                });

                // ── Delete checker fields ──
                document.getElementById('cfg-delete-checkers-btn').addEventListener('click', function(){
                    var btn = this, fst = document.getElementById('cfg-folder-ids-status');
                    btn.disabled = true; fst.textContent = 'Deleting checker fields…'; fst.style.color='#6b7280';
                    fetch(AJAX, { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_delete_checker_fields&nonce=' + NONCE })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        if (res.success) {
                            var d = res.data;
                            fst.textContent = '✓ Deleted ' + d.deleted.length + ' checker field(s).' + (d.errors.length ? ' Errors: '+d.errors.join(', ') : '');
                            fst.style.color = d.errors.length ? '#d97706' : '#16a34a';
                        } else { fst.textContent = '✗ ' + (res.data||'Error'); fst.style.color='#dc2626'; }
                    }).catch(function(){ btn.disabled=false; fst.textContent='✗ Request failed'; fst.style.color='#dc2626'; });
                });

                // ── Auto-detect folder IDs from existing GHL fields ──
                document.getElementById('cfg-detect-folders-btn').addEventListener('click', function(){
                    var btn = this, fst = document.getElementById('cfg-folder-ids-status');
                    btn.disabled = true;
                    fst.textContent = 'Detecting…'; fst.style.color = '#6b7280';
                    fetch(AJAX, { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_detect_folder_ids&nonce=' + NONCE })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        if (!res.success) { fst.textContent = '✗ ' + (res.data||'Error'); fst.style.color='#dc2626'; return; }
                        var detected  = res.data.detected;
                        var byName    = res.data.by_name || {};  // folder name → id, matched by name
                        var stored    = res.data.stored;

                        // ── Best case: GHL returned folders by name ──
                        var nameMatches = Object.keys(byName).length;
                        if (nameMatches > 0) {
                            // Fill inputs from by_name map
                            Object.keys(byName).forEach(function(name){
                                var k  = name.toLowerCase().replace(/ /g,'_');
                                var el = document.getElementById('cfg-fid-' + k);
                                if (el) el.value = byName[name];
                            });
                            fst.textContent = '✓ Matched ' + nameMatches + ' of 5 folders by name — saved automatically.';
                            fst.style.color = nameMatches === 5 ? '#16a34a' : '#d97706';
                            return;
                        }
                        // Pre-fill stored values first
                        Object.keys(stored).forEach(function(name){
                            var k = name.toLowerCase().replace(/ /g,'_');
                            var el = document.getElementById('cfg-fid-' + k);
                            if (el) el.value = stored[name];
                        });
                        // Auto-match detected folder IDs to our groups by scoring field key overlap
                        var ids = Object.keys(detected);
                        if (!ids.length) { fst.textContent = 'No folders detected — create folders in GHL UI, move one field into each, then retry.'; fst.style.color='#d97706'; return; }

                        // Checker fields score 999 so they always win unambiguously
                        var groupKeys = {
                            'contact_form':    ['cfg_checker_contact_form','treatment_type','patient_type','automation_tester'],
                            'router':          ['cfg_checker_router','latest_form_date'],
                            'invisalign_form': ['cfg_checker_invisalign_form','prev_orthodontic','dental_work','teeth_alignment','bite_issues','has_insurance'],
                            'implants_form':   ['cfg_checker_implants_form','implant_flow','implant_range','implant_toothlocation','implant_timemissing','implant_bonegraft',
                                               'implant_situationsingle','implant_teethcount','implant_teethlocation','implant_timemissingmult',
                                               'implant_bonegraftmult','implant_situationmult','implant_archselection','implant_situationarch',
                                               'implant_archduration','implant_insurance'],
                            'utm_forms':       ['cfg_checker_utm_forms','utmcampaign_custom','utmmedium_custom','utmcontent_custom','utmkeyword_custom','utmterm_custom','gclid_custom']
                        };
                        // Boost checker keys to guaranteed win
                        var checkerKeys = {
                            'contact_form':'cfg_checker_contact_form','router':'cfg_checker_router',
                            'invisalign_form':'cfg_checker_invisalign_form',
                            'implants_form':'cfg_checker_implants_form','utm_forms':'cfg_checker_utm_forms'
                        };

                        // Score each folder ID against each group
                        var scores = {}; // id => { gk: score }
                        ids.forEach(function(id){
                            var keys = (detected[id]||[]).map(function(k){ return k.toLowerCase(); });
                            scores[id] = {};
                            Object.keys(groupKeys).forEach(function(gk){
                                // Checker key present → guaranteed win
                                if (keys.indexOf(checkerKeys[gk]) >= 0) { scores[id][gk] = 999; return; }
                                var s = groupKeys[gk].filter(function(k){ return keys.indexOf(k) >= 0; }).length;
                                if (gk === 'implants_form') s += keys.filter(function(k){ return k.indexOf('implant_') === 0; }).length;
                                if (gk === 'utm_forms')     s += keys.filter(function(k){ return k.indexOf('utmcampaign') === 0 || k.indexOf('utmmedium') === 0 || k.indexOf('utmcontent') === 0 || k === 'gclid_custom'; }).length;
                                scores[id][gk] = s;
                            });
                        });

                        // Exclusive assignment: each folder ID → only the ONE group it scores highest for
                        // Then per group, pick the folder ID with the highest score
                        var bestMatch = {}; // gk => { id, score }
                        ids.forEach(function(id){
                            // Find which group this folder ID fits best
                            var topGk = null, topScore = 0;
                            Object.keys(groupKeys).forEach(function(gk){
                                if (scores[id][gk] > topScore) { topScore = scores[id][gk]; topGk = gk; }
                            });
                            if (!topGk || topScore === 0) return; // skip unrecognised folders
                            if (topScore > ((bestMatch[topGk] || {}).score || 0)) {
                                bestMatch[topGk] = { id: id, score: topScore };
                            }
                        });

                        var filled = 0;
                        Object.keys(bestMatch).forEach(function(gk){
                            var el = document.getElementById('cfg-fid-' + gk);
                            if (el) { el.value = bestMatch[gk].id; filled++; }
                        });

                        var unmatched = ids.filter(function(id){
                            return !Object.values(bestMatch).some(function(m){ return m.id === id; });
                        });

                        if (filled === 0) {
                            fst.textContent = 'No fields matched any folder — move at least one field per folder in GHL UI, then re-detect.';
                            fst.style.color = '#d97706';
                            return;
                        }

                        // Auto-save detected IDs immediately
                        fst.textContent = 'Saving…'; fst.style.color = '#6b7280';
                        var saveBody = 'action=cfg_save_folder_ids&nonce=' + NONCE;
                        FOLDER_KEYS.forEach(function(k){
                            var val = (document.getElementById('cfg-fid-' + k) || {}).value || '';
                            saveBody += '&folder_' + k + '=' + encodeURIComponent(val);
                        });
                        fetch(AJAX, { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: saveBody })
                        .then(function(r){ return r.json(); })
                        .then(function(sr){
                            var msg = (sr.success ? '✓ Auto-filled & saved ' : '⚠ Filled but save failed — ') + filled + ' of 5 folder IDs.';
                            if (unmatched.length) msg += ' ' + unmatched.length + ' unrecognised: ' + unmatched.join(', ');
                            if (filled < 5) msg += ' — ' + (5 - filled) + ' still missing, paste manually then Save.';
                            fst.textContent = msg;
                            fst.style.color = sr.success && filled === 5 ? '#16a34a' : '#d97706';
                        })
                        .catch(function(){ fst.textContent = '⚠ Filled but save request failed — click Save Folder IDs manually.'; fst.style.color='#d97706'; });
                    }).catch(function(){ btn.disabled=false; fst.textContent='✗ Request failed'; fst.style.color='#dc2626'; });
                });

                document.getElementById('cfg-fields-check-btn').addEventListener('click', function(){
                    var btn = this;
                    btn.disabled = true;
                    document.getElementById('cfg-fields-status').textContent = 'Checking…';
                    document.getElementById('cfg-fields-table').style.display = 'none';
                    document.getElementById('cfg-fields-create-all-btn').style.display = 'none';

                    fetch(AJAX, {
                        method: 'POST',
                        headers: {'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_check_ghl_fields&nonce=' + NONCE
                    })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        if (!res.success) {
                            document.getElementById('cfg-fields-status').textContent = '✗ ' + (res.data || 'Error');
                            document.getElementById('cfg-fields-status').style.color = '#dc2626';
                            return;
                        }
                        var fields  = res.data;
                        var missing = fields.filter(function(f){ return !f.exists; }).length;
                        document.getElementById('cfg-fields-status').textContent =
                            (fields.length - missing) + ' / ' + fields.length + ' fields exist' +
                            (missing ? ' — ' + missing + ' missing' : ' ✓');
                        document.getElementById('cfg-fields-status').style.color = missing ? '#d97706' : '#16a34a';

                        var tbody = document.getElementById('cfg-fields-tbody');
                        tbody.innerHTML = '';
                        var prevGroup = null;
                        fields.forEach(function(f){
                            if (f.group !== prevGroup) {
                                var gr = document.createElement('tr');
                                gr.innerHTML = '<td colspan="5" style="padding:12px 12px 4px;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#9ca3af;background:#f9fafb;">' + f.group + '</td>';
                                tbody.appendChild(gr);
                                prevGroup = f.group;
                            }
                            var tr = document.createElement('tr');
                            tr.id = 'cfg-field-row-' + f.key;
                            tr.style.borderBottom = '1px solid #f3f4f6';
                            tr.innerHTML =
                                '<td style="padding:8px 12px;">' +
                                    (f.exists
                                        ? '<span style="color:#16a34a;font-size:16px;">&#10003;</span>'
                                        : '<span style="color:#dc2626;font-size:16px;">&#10007;</span>') +
                                '</td>' +
                                '<td style="padding:8px 12px;color:#111827;">' + f.name + '</td>' +
                                '<td style="padding:8px 12px;font-family:monospace;color:#4b5563;font-size:12px;">' + f.key + '</td>' +
                                '<td style="padding:8px 12px;color:#6b7280;">' + f.group + '</td>' +
                                '<td style="padding:8px 12px;">' +
                                    (!f.exists
                                        ? '<button type="button" class="button" style="font-size:11px;padding:2px 10px;" onclick="cfgCreateField(\'' + f.key + '\',\'' + f.name.replace(/'/g,"\\'") + '\',\'' + f.group.replace(/'/g,"\\'") + '\',this)">Create</button>'
                                        : '') +
                                '</td>';
                            tbody.appendChild(tr);
                        });

                        document.getElementById('cfg-fields-table').style.display = 'table';
                        if (missing) document.getElementById('cfg-fields-create-all-btn').style.display = '';
                    })
                    .catch(function(e){
                        btn.disabled = false;
                        document.getElementById('cfg-fields-status').textContent = '✗ Request failed';
                        document.getElementById('cfg-fields-status').style.color = '#dc2626';
                    });
                });

                document.getElementById('cfg-fields-create-all-btn').addEventListener('click', function(){
                    var rows = document.querySelectorAll('#cfg-fields-tbody tr[id^="cfg-field-row-"]');
                    rows.forEach(function(row){
                        var btn = row.querySelector('button.button');
                        if (btn) btn.click();
                    });
                });

                document.getElementById('cfg-fields-move-btn').addEventListener('click', function(){
                    var btn = this;
                    var status = document.getElementById('cfg-fields-status');
                    btn.disabled = true;
                    status.textContent = 'Moving fields to folders…';
                    status.style.color = '#6b7280';
                    fetch(AJAX, {
                        method: 'POST',
                        headers: {'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_move_ghl_fields&nonce=' + NONCE
                    })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        if (res.success) {
                            var d = res.data;
                            var msg = '✓ Moved ' + d.moved + ' field(s) to folders';
                            if (d.skipped) msg += ' (' + d.skipped + ' already correct/missing)';
                            if (d.errors && d.errors.length) msg += ' — ' + d.errors.length + ' error(s): ' + d.errors.join('; ');
                            status.textContent = msg;
                            status.style.color = d.errors && d.errors.length ? '#d97706' : '#16a34a';
                        } else {
                            status.textContent = '✗ ' + (res.data || 'Error');
                            status.style.color = '#dc2626';
                        }
                    })
                    .catch(function(){
                        btn.disabled = false;
                        status.textContent = '✗ Request failed';
                        status.style.color = '#dc2626';
                    });
                });

                document.getElementById('cfg-fix-treatment-btn').addEventListener('click', function(){
                    var btn = this;
                    var status = document.getElementById('cfg-fields-status');
                    btn.disabled = true;
                    status.textContent = 'Updating Treatment Type field in GHL…';
                    status.style.color = '#6b7280';
                    fetch(AJAX, {
                        method: 'POST',
                        headers: {'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_fix_treatment_dropdown&nonce=' + NONCE
                    })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        status.textContent = res.success ? '✓ ' + res.data : '✗ ' + (res.data || 'Error');
                        status.style.color  = res.success ? '#16a34a' : '#dc2626';
                    })
                    .catch(function(){
                        btn.disabled = false;
                        status.textContent = '✗ Request failed';
                        status.style.color = '#dc2626';
                    });
                });

                document.getElementById('cfg-sync-treatment-btn').addEventListener('click', function(){
                    var btn = this;
                    var status = document.getElementById('cfg-fields-status');
                    btn.disabled = true;
                    status.textContent = 'Checking GHL options…';
                    status.style.color = '#6b7280';
                    fetch(AJAX, {
                        method: 'POST',
                        headers: {'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_sync_treatment_options&nonce=' + NONCE
                    })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        btn.disabled = false;
                        status.textContent = res.success ? '✓ ' + res.data : '✗ ' + (res.data || 'Error');
                        status.style.color  = res.success ? '#16a34a' : '#dc2626';
                    })
                    .catch(function(){
                        btn.disabled = false;
                        status.textContent = '✗ Request failed';
                        status.style.color = '#dc2626';
                    });
                });

                window.cfgCreateField = function(key, name, folder, btn) {
                    btn.disabled = true;
                    btn.textContent = '…';
                    fetch(AJAX, {
                        method: 'POST',
                        headers: {'Content-Type':'application/x-www-form-urlencoded'},
                        body: 'action=cfg_create_ghl_field&nonce=' + NONCE +
                              '&field_key=' + encodeURIComponent(key) +
                              '&field_name=' + encodeURIComponent(name) +
                              '&folder=' + encodeURIComponent(folder)
                    })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        var row = document.getElementById('cfg-field-row-' + key);
                        if (res.success) {
                            row.querySelector('td:first-child').innerHTML = '<span style="color:#16a34a;font-size:16px;">&#10003;</span>';
                            btn.remove();
                        } else {
                            btn.disabled = false;
                            btn.textContent = 'Retry';
                            btn.title = res.data || 'Error';
                        }
                    })
                    .catch(function(){
                        btn.disabled = false;
                        btn.textContent = 'Retry';
                    });
                };
            })();
            </script>
        </div><!-- /cfg-panel-body -->
    </div>
    <!-- ══════════════════ /GHL FIELDS PANEL ══════════════════ -->

    <!-- ═══ REVIEW FORM TAB ═══ -->
    <?php
    $rv = cfg_review_get();
    ?>
    <div id="cfg-rv" class="cfg-panel">
        <div class="cfg-panel-hdr">
            <h2>Review Form</h2>
            <p>Collect patient reviews and guide happy patients to Google. Unhappy patients submit private feedback instead. Shortcode: <code>[cfg_review_form]</code></p>
        </div>
        <div class="cfg-panel-body">

        <div class="imp-section-hdr" style="margin-top:0;">
            <div class="imp-section-icon" style="background:#fef9ec;color:#d97706;"><i class="fa-solid fa-star"></i></div>
            <div><h3>Review Destinations</h3><p>Where patients are sent to leave their review.</p></div>
        </div>
        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field cfg-full"><label>Clinic / Practice Name <span class="cfg-badge">used in review templates</span></label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[clinic_name]" value="<?= esc_attr( $rv['clinic_name'] ) ?>" placeholder="<?= esc_attr( get_bloginfo('name') ) ?>"/></div>
                <div class="cfg-field cfg-full"><label>Google Reviews URL</label><input type="url" name="<?= CFG_REVIEW_OPTION ?>[google_url]" value="<?= esc_url( $rv['google_url'] ) ?>" placeholder="https://g.page/r/.../review"/></div>
                <div class="cfg-field"><label>Facebook Reviews URL <span class="cfg-badge">optional</span></label><input type="url" name="<?= CFG_REVIEW_OPTION ?>[facebook_url]" value="<?= esc_url( $rv['facebook_url'] ) ?>" placeholder="https://facebook.com/.../reviews"/></div>
                <div class="cfg-field"><label>Yelp URL <span class="cfg-badge">optional</span></label><input type="url" name="<?= CFG_REVIEW_OPTION ?>[yelp_url]" value="<?= esc_url( $rv['yelp_url'] ) ?>" placeholder="https://yelp.com/biz/..."/></div>
            </div>
        </div>

        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#eff6ff;color:#2563eb;"><i class="fa-solid fa-list"></i></div>
            <div><h3>Form Options</h3><p>Configure the multi-select options patients see when leaving a good review.</p></div>
        </div>
        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field"><label>Treatment Options <span style="font-weight:400;color:#9ca3af;">— one per line</span></label><textarea name="<?= CFG_REVIEW_OPTION ?>[treatments]" rows="7"><?= esc_textarea( $rv['treatments'] ) ?></textarea></div>
                <div class="cfg-field"><label>Staff / Doctors <span style="font-weight:400;color:#9ca3af;">— one per line</span></label><textarea name="<?= CFG_REVIEW_OPTION ?>[staff]" rows="7"><?= esc_textarea( $rv['staff'] ) ?></textarea></div>
                <div class="cfg-field cfg-full"><label>Hidden Keyword Phrases <span style="font-weight:400;color:#9ca3af;">— one per line, woven naturally into generated reviews</span></label><textarea name="<?= CFG_REVIEW_OPTION ?>[keywords]" rows="5"><?= esc_textarea( $rv['keywords'] ) ?></textarea><p class="cfg-desc">e.g. "gentle team", "no wait time", "clean and modern", "easy parking". These rotate into reviews naturally — patients won't see this list.</p></div>
            </div>
        </div>

        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#fef2f2;color:#dc2626;"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div><h3>Negative Feedback Path</h3><p>Shown to patients who rate 1–3 stars or click "Could Be Better". Stays private — no Google redirect.</p></div>
        </div>
        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field cfg-full"><label>Thank You Message (bad path)</label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[bad_thanks_msg]" value="<?= esc_attr( $rv['bad_thanks_msg'] ) ?>"/></div>
            </div>
        </div>

        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#f0fdf4;color:#16a34a;"><i class="fa-solid fa-plug"></i></div>
            <div><h3>GHL Field Keys</h3><p>Custom field keys where review data is saved in GoHighLevel.</p></div>
        </div>
        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field"><label>Sentiment</label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[ghl_sentiment]" value="<?= esc_attr( $rv['ghl_sentiment'] ) ?>" style="font-family:monospace;" placeholder="review_sentiment"/></div>
                <div class="cfg-field"><label>Generated Review</label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[ghl_review]" value="<?= esc_attr( $rv['ghl_review'] ) ?>" style="font-family:monospace;" placeholder="review_text"/></div>
                <div class="cfg-field"><label>Treatments</label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[ghl_treatments]" value="<?= esc_attr( $rv['ghl_treatments'] ) ?>" style="font-family:monospace;" placeholder="review_treatments"/></div>
                <div class="cfg-field"><label>Staff Seen</label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[ghl_staff]" value="<?= esc_attr( $rv['ghl_staff'] ) ?>" style="font-family:monospace;" placeholder="review_staff"/></div>
                <div class="cfg-field"><label>Feedback (bad)</label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[ghl_feedback]" value="<?= esc_attr( $rv['ghl_feedback'] ) ?>" style="font-family:monospace;" placeholder="review_feedback"/></div>
                <div class="cfg-field"><label>Star Rating</label><input type="text" name="<?= CFG_REVIEW_OPTION ?>[ghl_stars]" value="<?= esc_attr( $rv['ghl_stars'] ) ?>" style="font-family:monospace;" placeholder="review_stars"/></div>
            </div>
        </div>

        <div class="imp-section-hdr" style="margin-top:28px;">
            <div class="imp-section-icon" style="background:#fdf4ff;color:#9333ea;"><i class="fa-solid fa-ruler-combined"></i></div>
            <div><h3>Page Settings</h3></div>
        </div>
        <div class="cfg-card-section">
            <div class="cfg-grid">
                <div class="cfg-field"><label>Page Top Padding (rem)</label><input type="number" step="0.5" name="<?= CFG_REVIEW_OPTION ?>[page_top_padding]" value="<?= esc_attr( $rv['page_top_padding'] ) ?>" placeholder="7"/></div>
                <div class="cfg-field"><label>Page Bottom Padding (rem)</label><input type="number" step="0.5" name="<?= CFG_REVIEW_OPTION ?>[page_bottom_padding]" value="<?= esc_attr( $rv['page_bottom_padding'] ) ?>" placeholder="7"/></div>
                <div class="cfg-field cfg-full">
                    <label>Hide Page Header</label>
                    <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="hidden" name="<?= CFG_REVIEW_OPTION ?>[hide_page_header]" value="0"/>
                        <input type="checkbox" name="<?= CFG_REVIEW_OPTION ?>[hide_page_header]" value="1" <?= ! empty( $rv['hide_page_header'] ) ? 'checked' : '' ?>/>
                        <span>Hide the theme <code>&lt;header&gt;</code> on pages using this form</span>
                    </label>
                    <span class="cfg-desc">Useful for full-page embed — hides the site navigation header so the form takes the full page.</span>
                </div>
            </div>
        </div>

        </div><!-- /cfg-panel-body -->
    </div>

    <div id="cfg-save-bar">
    <?php submit_button( 'Save All Settings', 'primary large' ); ?>
    </div>
    </form>

    <?php
    // ── Entries panel (outside the settings form) ──
    global $wpdb;
    $entries_table = $wpdb->prefix . 'cfg_entries';

    // Handle delete/clear actions
    if ( isset( $_GET['cfg_action'] ) && current_user_can( 'manage_options' ) ) {
        check_admin_referer( 'cfg_entries_action' );
        if ( $_GET['cfg_action'] === 'delete' && ! empty( $_GET['entry_id'] ) ) {
            $wpdb->delete( $entries_table, [ 'id' => absint( $_GET['entry_id'] ) ], [ '%d' ] );
            echo '<div class="notice notice-success is-dismissible"><p>Entry deleted.</p></div>';
        } elseif ( $_GET['cfg_action'] === 'clear_all' ) {
            $wpdb->query( "TRUNCATE TABLE {$entries_table}" );
            echo '<div class="notice notice-success is-dismissible"><p>All entries cleared.</p></div>';
        }
    }

    // Handle bulk delete
    if ( isset( $_POST['cfg_bulk_delete'] ) && ! empty( $_POST['entry_ids'] ) && current_user_can( 'manage_options' ) ) {
        check_admin_referer( 'cfg_bulk_delete' );
        $ids = array_map( 'absint', (array) $_POST['entry_ids'] );
        if ( $ids ) {
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$entries_table} WHERE id IN ({$placeholders})", $ids ) );
            echo '<div class="notice notice-success is-dismissible"><p>' . count( $ids ) . ' entries deleted.</p></div>';
        }
    }

    // Handle CSV export
    if ( isset( $_GET['cfg_action'] ) && $_GET['cfg_action'] === 'export_csv' && current_user_can( 'manage_options' ) ) {
        check_admin_referer( 'cfg_entries_action' );
        $all = $wpdb->get_results( "SELECT * FROM {$entries_table} ORDER BY created_at DESC", ARRAY_A );
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="form-entries-' . date('Y-m-d') . '.csv"' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, [ 'ID', 'Date', 'Form', 'First Name', 'Last Name', 'Email', 'Phone', 'GHL Status', 'Meta' ] );
        foreach ( $all as $row ) {
            fputcsv( $out, [ $row['id'], $row['created_at'], $row['form_type'], $row['first_name'], $row['last_name'], $row['email'], $row['phone'], $row['ghl_status'], $row['meta'] ] );
        }
        fclose( $out );
        exit;
    }

    // Filters
    $filter_type   = sanitize_text_field( $_GET['filter_type'] ?? '' );
    $filter_search = sanitize_text_field( $_GET['filter_search'] ?? '' );
    $filter_status = sanitize_text_field( $_GET['filter_status'] ?? '' );
    $per_page      = 25;
    $current_page  = max( 1, absint( $_GET['entries_page'] ?? 1 ) );
    $offset        = ( $current_page - 1 ) * $per_page;

    $where  = 'WHERE 1=1';
    $params = [];
    if ( $filter_type )   { $where .= ' AND form_type = %s';                         $params[] = $filter_type; }
    if ( $filter_status ) { $where .= ' AND ghl_status = %s';                        $params[] = $filter_status; }
    if ( $filter_search ) {
        $like = '%' . $wpdb->esc_like( $filter_search ) . '%';
        $where .= ' AND (first_name LIKE %s OR last_name LIKE %s OR email LIKE %s OR phone LIKE %s)';
        $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    }

    $count_sql = $params
        ? $wpdb->prepare( "SELECT COUNT(*) FROM {$entries_table} {$where}", $params )
        : "SELECT COUNT(*) FROM {$entries_table} {$where}";
    $total = (int) $wpdb->get_var( $count_sql );

    $rows_sql = $params
        ? $wpdb->prepare( "SELECT * FROM {$entries_table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", array_merge( $params, [ $per_page, $offset ] ) )
        : $wpdb->prepare( "SELECT * FROM {$entries_table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset );
    $rows = $wpdb->get_results( $rows_sql, ARRAY_A );

    $total_pages = max( 1, ceil( $total / $per_page ) );
    $base_url    = admin_url( 'admin.php?page=' . CFG_SLUG . '&cfg_tab=entries' );
    $nonce_url   = wp_nonce_url( $base_url, 'cfg_entries_action' );
    ?>

    <div id="cfg-entries-wrap" style="display:none;background:#fff;border:1px solid #e2e4e9;border-left:none;border-radius:0 10px 10px 0;min-height:580px;overflow:hidden;">
        <div class="cfg-panel-hdr"><h2>Entries</h2><p>All form submissions logged by the plugin.</p></div>
        <div class="cfg-panel-body" style="padding-top:8px;">

    <style>
    .cfg-entries-toolbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:14px 0 12px;}
    .cfg-entries-toolbar input[type=text]{padding:6px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;width:220px;}
    .cfg-entries-toolbar select{padding:6px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;}
    .cfg-entries-toolbar .spacer{flex:1;}
    #cfg-entries-table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #c3c4c7;border-radius:4px;overflow:hidden;}
    #cfg-entries-table th{background:#f6f7f7;padding:9px 12px;font-size:12px;font-weight:700;text-align:left;border-bottom:1px solid #c3c4c7;color:#1d2327;white-space:nowrap;}
    #cfg-entries-table td{padding:9px 12px;font-size:13px;border-bottom:1px solid #f0f0f1;vertical-align:middle;}
    #cfg-entries-table tr:last-child td{border-bottom:none;}
    #cfg-entries-table tr:hover td{background:#f9f9f9;}
    .cfg-badge-ok{display:inline-block;background:#dcfce7;color:#166534;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600;}
    .cfg-badge-error{display:inline-block;background:#fee2e2;color:#991b1b;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600;}
    .cfg-badge-form{display:inline-block;background:#e0e7ff;color:#3730a3;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600;}
    .cfg-entry-details{display:none;background:#f8fafc;border-top:1px solid #e5e7eb;padding:20px 16px;}
    .cfg-detail-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;}
    .cfg-detail-group{background:#fff;border:1px solid #e5e7eb;border-radius:7px;padding:14px 16px;}
    .cfg-detail-group-title{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#9ca3af;margin-bottom:10px;}
    .cfg-detail-row{display:flex;gap:8px;padding:5px 0;border-bottom:1px solid #f3f4f6;align-items:flex-start;}
    .cfg-detail-row:last-child{border-bottom:none;padding-bottom:0;}
    .cfg-detail-key{font-size:12px;font-weight:600;color:#6b7280;min-width:110px;flex-shrink:0;}
    .cfg-detail-val{font-size:12px;color:#111827;word-break:break-word;}
    .cfg-pagination{display:flex;align-items:center;gap:6px;margin-top:14px;font-size:13px;}
    .cfg-pagination a,.cfg-pagination span{padding:5px 10px;border:1px solid #c3c4c7;border-radius:4px;text-decoration:none;color:#2271b1;background:#fff;}
    .cfg-pagination span.current{background:#2271b1;color:#fff;border-color:#2271b1;}
    .cfg-count-bar{font-size:12px;color:#646970;margin-bottom:10px;}
    .cfg-bulk-bar{display:flex;gap:8px;align-items:center;margin-top:10px;}
    </style>

    <div class="cfg-entries-toolbar">
        <form method="get" action="" style="display:contents;">
            <input type="hidden" name="page" value="<?= esc_attr( CFG_SLUG ) ?>"/>
            <input type="hidden" name="cfg_tab" value="entries"/>
            <input type="text" name="filter_search" value="<?= esc_attr( $filter_search ) ?>" placeholder="Search name, email, phone…"/>
            <select name="filter_type">
                <option value="">All forms</option>
                <option value="contact"  <?= selected( $filter_type, 'contact',  false ) ?>>Contact Form</option>
                <option value="aligner"  <?= selected( $filter_type, 'aligner',  false ) ?>>Aligner Quiz</option>
                <option value="implant"  <?= selected( $filter_type, 'implant',  false ) ?>>Implant Estimator</option>
                <option value="review"   <?= selected( $filter_type, 'review',   false ) ?>>Review Form</option>
            </select>
            <select name="filter_status">
                <option value="">All statuses</option>
                <option value="ok"    <?= selected( $filter_status, 'ok',    false ) ?>>GHL OK</option>
                <option value="error" <?= selected( $filter_status, 'error', false ) ?>>GHL Error</option>
            </select>
            <button type="submit" class="button">Filter</button>
            <?php if ( $filter_type || $filter_search || $filter_status ): ?>
            <a href="<?= esc_url( $base_url ) ?>" class="button">Clear</a>
            <?php endif; ?>
        </form>
        <div class="spacer"></div>
        <a href="<?= esc_url( add_query_arg( [ 'cfg_action' => 'export_csv' ], $nonce_url ) ) ?>" class="button">⬇ Export CSV</a>
        <?php if ( $total > 0 ): ?>
        <a href="<?= esc_url( add_query_arg( [ 'cfg_action' => 'clear_all' ], $nonce_url ) ) ?>"
           class="button" style="color:#b91c1c;border-color:#fca5a5;"
           onclick="return confirm('Delete ALL <?= $total ?> entries? This cannot be undone.')">🗑 Clear All</a>
        <?php endif; ?>
    </div>

    <div class="cfg-count-bar">
        Showing <?= $total === 0 ? 0 : $offset + 1 ?>–<?= min( $offset + $per_page, $total ) ?> of <strong><?= $total ?></strong> entries
    </div>

    <form method="post" action="">
    <?php wp_nonce_field( 'cfg_bulk_delete' ); ?>
    <input type="hidden" name="cfg_tab" value="entries"/>

    <table id="cfg-entries-table">
    <thead>
        <tr>
            <th><input type="checkbox" id="cfg-check-all" onclick="document.querySelectorAll('.cfg-entry-chk').forEach(c=>c.checked=this.checked)"/></th>
            <th>Date</th>
            <th>Name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Form</th>
            <th>GHL</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
    <?php if ( empty( $rows ) ): ?>
        <tr><td colspan="8" style="text-align:center;padding:32px;color:#646970;">No entries yet.</td></tr>
    <?php else: foreach ( $rows as $row ):
        $meta    = json_decode( $row['meta'] ?? '{}', true ) ?: [];
        $form_labels = [ 'contact' => 'Contact Form', 'aligner' => 'Aligner Quiz', 'implant' => 'Implant Estimator', 'review' => 'Review Form' ];
        $form_label  = $form_labels[ $row['form_type'] ] ?? $row['form_type'];
    ?>
        <tr style="cursor:pointer;" onclick="cfgToggleDetail(<?= $row['id'] ?>)">
            <td onclick="event.stopPropagation()"><input type="checkbox" name="entry_ids[]" value="<?= $row['id'] ?>" class="cfg-entry-chk"/></td>
            <td><?= esc_html( date( 'M j, Y g:ia', strtotime( $row['created_at'] ) ) ) ?></td>
            <td><?= esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) ?></td>
            <td><?= esc_html( $row['email'] ) ?></td>
            <td><?= esc_html( $row['phone'] ) ?></td>
            <td><span class="cfg-badge-form"><?= esc_html( $form_label ) ?></span></td>
            <td><span class="cfg-badge-<?= $row['ghl_status'] === 'ok' ? 'ok' : 'error' ?>"><?= $row['ghl_status'] === 'ok' ? '✓ Sent' : '✗ Error' ?></span></td>
            <td onclick="event.stopPropagation()">
                <a href="<?= esc_url( add_query_arg( [ 'cfg_action' => 'delete', 'entry_id' => $row['id'] ], $nonce_url ) ) ?>"
                   class="button button-small" style="color:#b91c1c;"
                   onclick="return confirm('Delete this entry?')">Delete</a>
            </td>
        </tr>
        <tr id="cfg-detail-<?= $row['id'] ?>"><td colspan="8" style="padding:0;">
            <div class="cfg-entry-details">
            <?php
            // ── Label map ──
            $label_map = [
                // Estimate
                'flow'              => 'Treatment Path',
                'range'             => 'Estimated Range',
                'range_type'        => 'Range Type',
                // Implant single
                'toothLocation'     => 'Tooth Location',
                'timeMissing'       => 'Time Missing',
                'boneGraft'         => 'Bone Graft',
                'situationSingle'   => 'Situation',
                // Implant multiple
                'teethCount'        => 'Tooth Count',
                'teethLocation'     => 'Teeth Location',
                'timeMissingMult'   => 'Time Missing',
                'boneGraftMult'     => 'Bone Graft',
                'situationMult'     => 'Situation',
                // Implant full arch
                'archSelection'     => 'Arch Selection',
                'situationArch'     => 'Situation',
                'archDuration'      => 'Duration',
                // Insurance
                'insurance'         => 'Insurance',
                // Contact form
                'treatment'         => 'Treatment Interest',
                'patient_type'      => 'Patient Type',
                // Aligner answers (dynamic keys)
                // UTM
                'utm_campaign'      => 'UTM Campaign',
                'utm_medium'        => 'UTM Medium',
                'utm_content'       => 'UTM Content',
                'utm_keyword'       => 'UTM Keyword',
                'gclid'             => 'Google Click ID',
            ];
            $utm_keys  = [ 'utm_campaign', 'utm_medium', 'utm_content', 'utm_keyword', 'gclid' ];
            $est_keys  = [ 'flow', 'range', 'range_type' ];
            $quiz_keys = array_diff( array_keys( $meta ), array_merge( $est_keys, $utm_keys ) );

            $det_row = function( $k, $v ) use ( $label_map ) {
                $label = $label_map[ $k ] ?? ucwords( str_replace( '_', ' ', $k ) );
                $val   = is_array( $v ) ? implode( ', ', $v ) : $v;
                if ( $val === '' ) return '';
                return '<div class="cfg-detail-row"><span class="cfg-detail-key">' . esc_html( $label ) . '</span><span class="cfg-detail-val">' . esc_html( $val ) . '</span></div>';
            };
            ?>
            <div class="cfg-detail-grid">

                <!-- Contact Info -->
                <div class="cfg-detail-group">
                    <div class="cfg-detail-group-title">Contact</div>
                    <div class="cfg-detail-row"><span class="cfg-detail-key">Name</span><span class="cfg-detail-val"><?= esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) ?></span></div>
                    <div class="cfg-detail-row"><span class="cfg-detail-key">Email</span><span class="cfg-detail-val"><a href="mailto:<?= esc_attr( $row['email'] ) ?>" style="color:#2271b1;"><?= esc_html( $row['email'] ) ?></a></span></div>
                    <div class="cfg-detail-row"><span class="cfg-detail-key">Phone</span><span class="cfg-detail-val"><a href="tel:<?= esc_attr( $row['phone'] ) ?>" style="color:#2271b1;"><?= esc_html( $row['phone'] ) ?></a></span></div>
                    <div class="cfg-detail-row"><span class="cfg-detail-key">Submitted</span><span class="cfg-detail-val"><?= esc_html( date( 'M j, Y g:ia', strtotime( $row['created_at'] ) ) ) ?></span></div>
                    <div class="cfg-detail-row"><span class="cfg-detail-key">GHL Status</span><span class="cfg-detail-val"><?= $row['ghl_status'] === 'ok' ? '<span style="color:#16a34a;font-weight:600;">✓ Sent (HTTP ' . ( $meta['_ghl_http_code'] ?? '?' ) . ')</span>' : '<span style="color:#b91c1c;font-weight:600;">✗ Failed (HTTP ' . ( $meta['_ghl_http_code'] ?? '?' ) . ')</span>' ?></span></div>
                    <?php if ( ! empty( $meta['_ghl_response']['contact']['id'] ) ): ?>
                    <div class="cfg-detail-row"><span class="cfg-detail-key">GHL Contact ID</span><span class="cfg-detail-val" style="font-family:monospace;font-size:12px;"><?= esc_html( $meta['_ghl_response']['contact']['id'] ) ?></span></div>
                    <?php endif; ?>
                </div>

                <?php if ( ! empty( $meta['_ghl_fields_sent'] ) ): ?>
                <div class="cfg-detail-group">
                    <div class="cfg-detail-group-title">Custom Fields Sent to GHL</div>
                    <?php foreach ( $meta['_ghl_fields_sent'] as $cf ): ?>
                    <div class="cfg-detail-row">
                        <span class="cfg-detail-key" style="font-family:monospace;font-size:12px;"><?= esc_html( $cf['key'] ) ?></span>
                        <span class="cfg-detail-val"><?= esc_html( $cf['field_value'] ) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( array_intersect_key( $meta, array_flip( $est_keys ) ) ) ): ?>
                <!-- Estimate -->
                <div class="cfg-detail-group">
                    <div class="cfg-detail-group-title">Estimate</div>
                    <?php foreach ( $est_keys as $k ): if ( empty( $meta[$k] ) ) continue; echo $det_row( $k, $meta[$k] ); endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $quiz_keys ) && array_filter( array_intersect_key( $meta, array_flip( $quiz_keys ) ) ) ): ?>
                <!-- Answers -->
                <div class="cfg-detail-group">
                    <div class="cfg-detail-group-title">Quiz Answers</div>
                    <?php foreach ( $quiz_keys as $k ): if ( empty( $meta[$k] ) ) continue; echo $det_row( $k, $meta[$k] ); endforeach; ?>
                </div>
                <?php endif; ?>

                <?php
                $utm_present = array_filter( array_intersect_key( $meta, array_flip( $utm_keys ) ) );
                if ( ! empty( $utm_present ) ): ?>
                <!-- Traffic Source -->
                <div class="cfg-detail-group">
                    <div class="cfg-detail-group-title">Traffic Source</div>
                    <?php foreach ( $utm_keys as $k ): if ( empty( $meta[$k] ) ) continue; echo $det_row( $k, $meta[$k] ); endforeach; ?>
                </div>
                <?php endif; ?>

            </div>
            </div>
        </td></tr>
    <?php endforeach; endif; ?>
    </tbody>
    </table>

    <div class="cfg-bulk-bar">
        <button type="submit" name="cfg_bulk_delete" class="button" style="color:#b91c1c;" onclick="return document.querySelectorAll('.cfg-entry-chk:checked').length > 0 || (alert('No entries selected.'), false)">Delete Selected</button>
    </div>
    </form>

    <?php if ( $total_pages > 1 ): ?>
    <div class="cfg-pagination">
        <?php for ( $p = 1; $p <= $total_pages; $p++ ): ?>
            <?php if ( $p === $current_page ): ?>
                <span class="current"><?= $p ?></span>
            <?php else: ?>
                <a href="<?= esc_url( add_query_arg( [ 'entries_page' => $p, 'filter_type' => $filter_type, 'filter_search' => $filter_search, 'filter_status' => $filter_status ], $base_url ) ) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

        </div><!-- /cfg-panel-body -->
    </div><!-- /cfg-entries-wrap -->

    <?php
    // ── Analytics panel ──
    $an_range = cfg_analytics_resolve_range( '1m' ); // default; AJAX overrides client-side

    ?>

    <div id="cfg-analytics-wrap" style="display:none;background:#fff;border:1px solid #e2e4e9;border-left:none;border-radius:0 10px 10px 0;min-height:580px;overflow:hidden;">
        <div class="cfg-panel-hdr"><h2>Analytics</h2><p>Conversion stats and source breakdown for all forms.</p></div>
        <div class="cfg-panel-body">
    <style>
    .cfg-an-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px;}
    .cfg-an-card{background:#fff;border:1px solid #e8eaed;border-radius:12px;padding:22px 24px;box-shadow:0 1px 4px rgba(0,0,0,.06);}
    .cfg-an-card h3{margin:0 0 18px;font-size:11px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;}
    .cfg-bar-chart{display:flex;align-items:stretch;gap:2px;height:90px;margin-bottom:6px;}
    .cfg-bar-col{flex:1;height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;min-width:0;position:relative;cursor:default;}
    .cfg-bar{width:100%;background:#2271b1;border-radius:3px 3px 0 0;min-height:4px;transition:opacity .15s;}
    .cfg-bar-stack{width:100%;display:flex;flex-direction:column-reverse;overflow:hidden;border-radius:3px 3px 0 0;min-height:4px;transition:opacity .15s;}
    .cfg-bar-stack > div{min-height:2px;width:100%;}
    .cfg-bar-col:hover .cfg-bar-stack,.cfg-bar-col:hover .cfg-bar{opacity:.85;}
    .cfg-bar-tip{position:absolute;bottom:calc(100% + 8px);left:50%;transform:translateX(-50%);background:#111827;color:#fff;padding:10px 12px;border-radius:8px;font-size:11.5px;line-height:1.45;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .15s;z-index:10;min-width:170px;text-align:left;box-shadow:0 4px 12px rgba(0,0,0,.18);}
    .cfg-bar-tip::after{content:'';position:absolute;top:100%;left:50%;transform:translateX(-50%);border:5px solid transparent;border-top-color:#111827;}
    .cfg-bar-col:hover .cfg-bar-tip{opacity:1;}
    .cfg-bar-tip-row{display:flex;justify-content:space-between;gap:14px;margin-top:3px;}
    .cfg-bar-tip-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px;vertical-align:middle;}
    .cfg-src-row{display:flex;align-items:center;gap:10px;margin-bottom:12px;}
    .cfg-src-bar-bg{flex:1;background:#f3f4f6;border-radius:6px;height:10px;overflow:hidden;}
    .cfg-src-bar-fill{height:100%;border-radius:6px;}
    .cfg-src-label{font-size:12px;color:#374151;width:140px;flex-shrink:0;}
    .cfg-src-count{font-size:12px;color:#6b7280;width:28px;text-align:right;flex-shrink:0;}
    .cfg-stat-row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid #f3f4f6;}
    .cfg-stat-row:last-child{border-bottom:none;}
    .cfg-an-full{grid-column:span 2;}
    .cfg-an-stat-tile{background:#f8fafc;border-radius:10px;padding:16px;text-align:center;}
    .cfg-an-stat-tile .cfg-an-stat-num{font-size:28px;font-weight:700;color:#1d2327;line-height:1;}
    .cfg-an-stat-tile .cfg-an-stat-lbl{font-size:10px;font-weight:600;color:#9ca3af;margin-top:5px;text-transform:uppercase;letter-spacing:.07em;}
    .cfg-an-range-bar{display:flex;align-items:center;gap:4px;flex-wrap:wrap;margin-bottom:18px;padding:0;background:transparent;border:none;}
    .cfg-an-range-bar > span:first-child{font-size:11px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-right:6px;}
    .cfg-an-range-bar button{font-size:11.5px;padding:5px 11px;border-radius:14px;color:#475569;border:1px solid #e5e7eb;background:#fff;white-space:nowrap;cursor:pointer;transition:background .12s,border-color .12s,color .12s;font-weight:500;}
    .cfg-an-range-bar button:hover{background:#f8fafc;border-color:#cbd5e1;color:#1d2327;}
    .cfg-an-range-bar button.active{background:#2271b1;color:#fff;border-color:#2271b1;font-weight:600;}
    .cfg-an-range-bar .cfg-custom-wrap{display:flex;align-items:center;gap:6px;}
    .cfg-an-range-bar .cfg-custom-wrap input[type=date]{font-size:12px;padding:4px 8px;border:1px solid #e5e7eb;border-radius:6px;}
    </style>

    <!-- Range bar — fully JS-driven, no page reload -->
    <div class="cfg-an-range-bar" id="cfg-an-range-bar">
        <span>Date range</span>
        <button data-preset="today">Today</button>
        <button data-preset="yesterday">Yesterday</button>
        <button data-preset="1w">Last 1 week</button>
        <button data-preset="2w">Last 2 weeks</button>
        <button data-preset="1m" class="active">Last 1 month</button>
        <button data-preset="3m">Last 3 months</button>
        <button data-preset="1y">Last 1 year</button>
        <button data-preset="custom" id="cfg-an-custom-btn">Custom</button>
        <span class="cfg-custom-wrap" id="cfg-an-custom-wrap" style="display:none;">
            <input type="date" id="cfg-an-from">
            <span style="font-size:12px;color:#6b7280;">to</span>
            <input type="date" id="cfg-an-to">
            <button id="cfg-an-go" style="background:#2271b1;color:#fff;border-color:#2271b1;">Go</button>
        </span>
        <span id="cfg-an-label" style="font-size:12px;color:#6b7280;margin-left:auto;">Last 30 days</span>
        <span id="cfg-an-spinner" style="display:none;font-size:12px;color:#6b7280;">Loading…</span>
    </div>

    <div id="cfg-analytics-body">
        <?= cfg_render_analytics_inner( $an_range ) ?>
    </div>

        </div><!-- /cfg-panel-body -->
    </div><!-- /cfg-analytics-wrap -->

    <?php
    // ── Form Locations panel ─────────────────────────────────────────
    $cfg_shortcodes = [
        'contact_form_ghl'    => 'Contact Form',
        'implant_estimator_ghl' => 'Implant Estimator',
        'aligner_form_ghl'    => 'Aligner / Invisalign Quiz',
        'cfg_review_form'     => 'Review Form',
    ];
    $cfg_loc_results = [];
    $cfg_posts = get_posts( [ 'post_type' => [ 'page', 'post' ], 'posts_per_page' => -1, 'post_status' => 'publish' ] );
    foreach ( $cfg_posts as $cfg_post ) {
        foreach ( $cfg_shortcodes as $sc => $sc_label ) {
            if ( has_shortcode( $cfg_post->post_content, $sc ) ) {
                $cfg_loc_results[ $sc ][] = [
                    'id'    => $cfg_post->ID,
                    'title' => $cfg_post->post_title,
                    'url'   => get_permalink( $cfg_post->ID ),
                    'edit'  => get_edit_post_link( $cfg_post->ID ),
                ];
            }
        }
    }
    ?>
    <div id="cfg-locations-wrap" style="display:none;background:#fff;border:1px solid #e2e4e9;border-left:none;border-radius:0 10px 10px 0;min-height:580px;overflow:hidden;">
        <div style="padding:28px 32px;">
            <h2 style="font-size:1.15rem;font-weight:600;margin:0 0 6px;color:#1e1e2d;">Form Locations</h2>
            <p style="color:#6b7280;font-size:0.875rem;margin:0 0 24px;">All published pages/posts that contain each shortcode.</p>
            <?php foreach ( $cfg_shortcodes as $sc => $sc_label ): ?>
            <div style="margin-bottom:28px;">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
                    <code style="font-size:0.8rem;background:#f3f4f6;padding:3px 8px;border-radius:4px;color:#374151;">[<?= esc_html( $sc ) ?>]</code>
                    <span style="font-weight:600;font-size:0.9rem;color:#111827;"><?= esc_html( $sc_label ) ?></span>
                </div>
                <?php if ( empty( $cfg_loc_results[ $sc ] ) ): ?>
                    <p style="color:#9ca3af;font-size:0.85rem;margin:0;padding:10px 12px;background:#fafafa;border:1px solid #f0f0f0;border-radius:6px;">Not used on any published page or post.</p>
                <?php else: ?>
                    <table style="width:100%;border-collapse:collapse;font-size:0.875rem;">
                        <thead>
                            <tr style="background:#f9fafb;border-bottom:1px solid #e5e7eb;">
                                <th style="text-align:left;padding:8px 12px;font-weight:600;color:#374151;">Page / Post</th>
                                <th style="text-align:left;padding:8px 12px;font-weight:600;color:#374151;">URL</th>
                                <th style="text-align:center;padding:8px 12px;font-weight:600;color:#374151;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $cfg_loc_results[ $sc ] as $loc ): ?>
                            <tr style="border-bottom:1px solid #f3f4f6;">
                                <td style="padding:9px 12px;color:#111827;font-weight:500;"><?= esc_html( $loc['title'] ) ?></td>
                                <td style="padding:9px 12px;"><a href="<?= esc_url( $loc['url'] ) ?>" target="_blank" style="color:#2563eb;text-decoration:none;font-size:0.8rem;"><?= esc_html( parse_url( $loc['url'], PHP_URL_PATH ) ?: '/' ) ?></a></td>
                                <td style="padding:9px 12px;text-align:center;">
                                    <a href="<?= esc_url( $loc['url'] ) ?>" target="_blank" style="display:inline-flex;align-items:center;gap:4px;font-size:0.78rem;color:#2563eb;text-decoration:none;margin-right:8px;"><i class="fa-solid fa-arrow-up-right-from-square" style="font-size:0.7rem;"></i> View</a>
                                    <a href="<?= esc_url( $loc['edit'] ) ?>" style="display:inline-flex;align-items:center;gap:4px;font-size:0.78rem;color:#6b7280;text-decoration:none;"><i class="fa-solid fa-pencil" style="font-size:0.7rem;"></i> Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div><!-- /cfg-locations-wrap -->

    </div><!-- /cfg-main -->
    </div><!-- /cfg-root -->

    <script>
    function cfgToggleDetail(id) {
        var row = document.getElementById('cfg-detail-' + id);
        if (!row) return;
        var detail = row.querySelector('.cfg-entry-details');
        if (detail) detail.style.display = detail.style.display === 'block' ? 'none' : 'block';
    }
    </script>

    <script>
    /* ── Sidebar group toggle ── */
    function cfgToggleGroup(grp) {
        var hdr  = document.querySelector('#cfg-grp-' + grp + ' .cfg-nav-group-hdr');
        var body = document.getElementById('cfg-grpb-' + grp);
        if (!hdr || !body) return;
        var isOpen = hdr.classList.contains('open');
        if (isOpen) {
            hdr.classList.remove('open');
            body.style.maxHeight = '0';
        } else {
            hdr.classList.add('open');
            body.style.maxHeight = body.scrollHeight + 'px';
        }
    }
    function cfgOpenGroup(grp) {
        var hdr  = document.querySelector('#cfg-grp-' + grp + ' .cfg-nav-group-hdr');
        var body = document.getElementById('cfg-grpb-' + grp);
        if (!hdr || !body || hdr.classList.contains('open')) return;
        hdr.classList.add('open');
        body.style.maxHeight = body.scrollHeight + 'px';
    }

    /* ── Tab navigation ── */
    function cfgTab(el, id) {
        document.querySelectorAll('.cfg-nav-item').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.cfg-panel').forEach(p => p.classList.remove('active'));
        el.classList.add('active');
        // Auto-expand parent group if item is inside one
        var grp = el.getAttribute('data-group');
        if (grp) cfgOpenGroup(grp);
        var isOuter = (id === 'entries' || id === 'analytics' || id === 'locations');
        var saveBar       = document.getElementById('cfg-save-bar');
        var entriesWrap   = document.getElementById('cfg-entries-wrap');
        var analyticsWrap = document.getElementById('cfg-analytics-wrap');
        var locationsWrap = document.getElementById('cfg-locations-wrap');
        if (saveBar)        saveBar.style.display        = isOuter ? 'none' : '';
        if (entriesWrap)    entriesWrap.style.display    = id === 'entries'    ? 'block' : 'none';
        if (analyticsWrap)  analyticsWrap.style.display  = id === 'analytics'  ? 'block' : 'none';
        if (locationsWrap)  locationsWrap.style.display  = id === 'locations'  ? 'block' : 'none';
        if (!isOuter) document.getElementById('cfg-' + id).classList.add('active');
        try {
            var u = new URL(window.location.href);
            u.searchParams.set('cfg_tab', id);
            history.replaceState(null, '', u.toString());
        } catch(e) {}
    }
    function syncColor(textId, val) {
        var el = document.getElementById(textId); if (el) el.value = val;
    }
    function syncPicker(pickerId, val) {
        if (/^#[0-9a-f]{6}$/i.test(val)) { var el = document.getElementById(pickerId); if (el) el.value = val; }
    }

    /* ── Analytics range-bar ── */
    var CFG_AN_NONCE = '<?= wp_create_nonce("cfg_analytics_nonce") ?>';

    function cfgAnalyticsLoad(preset, from, to) {
        var bar     = document.getElementById('cfg-an-range-bar');
        var body    = document.getElementById('cfg-analytics-body');
        var label   = document.getElementById('cfg-an-label');
        var spinner = document.getElementById('cfg-an-spinner');
        if (!bar || !body) return;
        bar.querySelectorAll('[data-preset]').forEach(function(b) {
            b.classList.toggle('active', b.getAttribute('data-preset') === preset);
        });
        if (spinner) spinner.style.display = 'inline';
        var data = new URLSearchParams({
            action: 'cfg_analytics_refresh',
            nonce:  CFG_AN_NONCE,
            preset: preset,
            from:   from || '',
            to:     to   || ''
        });
        fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: data })
            .then(function(r) { return r.json(); })
            .then(function(j) {
                if (j.success) {
                    body.innerHTML = j.data.html;
                    if (label) label.textContent = j.data.label;
                }
            })
            .catch(function() {})
            .finally(function() { if (spinner) spinner.style.display = 'none'; });
    }

    (function() {
        var bar = document.getElementById('cfg-an-range-bar');
        if (!bar) return;
        bar.querySelectorAll('[data-preset]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var preset = btn.getAttribute('data-preset');
                if (preset === 'custom') {
                    var wrap = document.getElementById('cfg-an-custom-wrap');
                    if (wrap) wrap.style.display = wrap.style.display === 'none' ? 'flex' : 'none';
                    return;
                }
                cfgAnalyticsLoad(preset, '', '');
            });
        });
        var goBtn = document.getElementById('cfg-an-go');
        if (goBtn) {
            goBtn.addEventListener('click', function() {
                var from = (document.getElementById('cfg-an-from') || {}).value || '';
                var to   = (document.getElementById('cfg-an-to')   || {}).value || '';
                if (!from || !to) return;
                cfgAnalyticsLoad('custom', from, to);
            });
        }
    })();

    /* ── Per-form analytics sub-tabs (All Forms / Implant / Aligner / Contact) ── */
    (function(){
        var body = document.getElementById('cfg-analytics-body');
        if (!body) return;
        function applyAnSubtab(name) {
            var nav   = body.querySelector('.cfg-an-tabnav');
            if (!nav) return;
            var btn = nav.querySelector('button[data-an-tab="'+name+'"]');
            if (!btn) { name = 'all'; btn = nav.querySelector('button[data-an-tab="all"]'); }
            if (!btn) return;
            nav.querySelectorAll('button[data-an-tab]').forEach(function(b){
                b.classList.toggle('active', b.getAttribute('data-an-tab') === name);
            });
            body.querySelectorAll('.cfg-an-tab-content').forEach(function(c){
                c.classList.toggle('active', c.getAttribute('data-an-tab') === name);
            });
            try { sessionStorage.setItem('cfg_an_subtab', name); } catch(e){}
        }
        // Delegated click handler (survives AJAX innerHTML replacements)
        body.addEventListener('click', function(e){
            var btn = e.target && e.target.closest && e.target.closest('.cfg-an-tabnav button[data-an-tab]');
            if (!btn) return;
            applyAnSubtab(btn.getAttribute('data-an-tab'));
        });
        function restore() {
            var saved = null;
            try { saved = sessionStorage.getItem('cfg_an_subtab'); } catch(e){}
            if (saved) applyAnSubtab(saved);
        }
        restore();
        // Re-apply after AJAX refresh swaps the inner HTML
        new MutationObserver(restore).observe(body, { childList: true });
    })();

    /* ── Tab restore (must run after cfgTab is defined) ── */
    (function() {
        var params    = new URLSearchParams(window.location.search);
        var activeTab = params.get('cfg_tab');
        if (activeTab) {
            var tab = document.querySelector('.cfg-nav-item[onclick*="cfgTab(this,\'' + activeTab + '\')"]');
            if (tab) tab.click();
        }
    })();

    </script>
    <?php
}

// ═══════════════════════════════════════════════════════════════
//  SHARED HELPERS
// ═══════════════════════════════════════════════════════════════
function cfg_font_setup( $s ) {
    $stacks = [
        'system'     => "-apple-system, BlinkMacSystemFont, 'Segoe UI', Helvetica, Arial, sans-serif",
        'inter'      => "'Inter', sans-serif",
        'roboto'     => "'Roboto', sans-serif",
        'open-sans'  => "'Open Sans', sans-serif",
        'lato'       => "'Lato', sans-serif",
        'poppins'    => "'Poppins', sans-serif",
        'montserrat' => "'Montserrat', sans-serif",
    ];
    $urls = [
        'inter'      => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap',
        'roboto'     => 'https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap',
        'open-sans'  => 'https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600&display=swap',
        'lato'       => 'https://fonts.googleapis.com/css2?family=Lato:wght@400;700&display=swap',
        'poppins'    => 'https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap',
        'montserrat' => 'https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600&display=swap',
    ];
    if ( $s['font_family'] === 'custom' ) {
        return [
            'stack' => ! empty( $s['custom_font_name'] ) ? "'{$s['custom_font_name']}', sans-serif" : 'sans-serif',
            'url'   => ! empty( $s['custom_font_url'] ) ? esc_url( $s['custom_font_url'] ) : '',
        ];
    }
    return [
        'stack' => $stacks[ $s['font_family'] ] ?? $stacks['system'],
        'url'   => $urls[ $s['font_family'] ] ?? '',
    ];
}

// SVG icon helper
function cfg_icon( $name, $size = 24 ) {
    $icons = [
        'phone'   => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'mail'    => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'map'     => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'clock'   => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'arrow'   => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'instagram' => '<rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/>',
        'facebook'  => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
        'tiktok'    => '<path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/>',
        'youtube'   => '<path d="M2.5 17a24.12 24.12 0 0 1 0-10 2 2 0 0 1 1.4-1.4 49.56 49.56 0 0 1 16.2 0A2 2 0 0 1 21.5 7a24.12 24.12 0 0 1 0 10 2 2 0 0 1-1.4 1.4 49.55 49.55 0 0 1-16.2 0A2 2 0 0 1 2.5 17"/><polygon points="10 15 15 12 10 9 10 15"/>',
        'x'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    ];
    $path = $icons[ $name ] ?? $icons['message'];
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
}

function cfg_recaptcha_script( $site_key ) {
    if ( empty( $site_key ) ) return '';
    return '<script src="https://www.google.com/recaptcha/api.js?render=' . esc_attr( $site_key ) . '"></script>';
}

// ═══════════════════════════════════════════════════════════════
//  SHORTCODE: [contact_form_ghl]
// ═══════════════════════════════════════════════════════════════
add_shortcode( 'contact_form_ghl', 'cfg_shortcode' );

function cfg_shortcode( $atts = [], $embed = false ) {
    $s    = cfg_get();
    if ( $embed ) $s['show_hero'] = '0';
    $font = cfg_font_setup( $s );

    $cr  = absint( $s['card_radius'] )  . 'px';
    $ir  = absint( $s['input_radius'] ) . 'px';
    $br  = absint( $s['btn_radius']   ) . 'px';
    $pri = esc_attr( $s['primary_color'] );
    $bg  = esc_attr( $s['bg_color'] );
    $tc  = esc_attr( $s['text_color'] );
    $mc  = esc_attr( $s['muted_color'] );
    $bc  = esc_attr( $s['border_color'] );
    $bw  = esc_attr( $s['font_weight_bold'] );
    $nw  = esc_attr( $s['font_weight_normal'] );

    $card_style  = "background:{$bg};border-radius:{$cr};padding:2rem 2.5rem;box-sizing:border-box;";
    if ( $s['card_border'] === '1' ) $card_style .= "border:1px solid {$bc};";
    if ( $s['card_shadow'] === '1' ) $card_style .= "box-shadow:0 4px 24px rgba(0,0,0,0.08);";

    $input_style = "width:100%;padding:0.75rem 1rem;border:1px solid {$bc};border-radius:{$ir};font-size:0.875rem;background:{$bg};color:{$tc};box-sizing:border-box;font-family:inherit;";
    $label_style = "display:block;margin-bottom:0.5rem;font-weight:{$bw};color:{$tc};font-size:0.875rem;";

    $treatments = array_filter( array_map( 'trim', explode( "\n", $s['treatment_options'] ) ) );
    $nonce      = wp_create_nonce( 'cfg_submit' );
    $tp         = floatval( $s['page_top_padding'] ?: 7 ) . 'rem';

    ob_start();
    if ( $font['url'] ) echo '<link rel="stylesheet" href="' . esc_url( $font['url'] ) . '"/>';
    echo cfg_recaptcha_script( $s['spam_recaptcha_site'] );
    ?>
    <style>
    #cfg-wrap *{box-sizing:border-box;}
    #cfg-wrap input:focus,#cfg-wrap select:focus{outline:none;box-shadow:0 0 0 3px <?= $pri ?>33;border-color:<?= $pri ?> !important;}
    #cfg-wrap button[type=submit]:hover{<?= $s['btn_hover_bg_color'] ? 'background:' . esc_attr( $s['btn_hover_bg_color'] ) . '!important;' . ( $s['btn_hover_text_color'] ? 'color:' . esc_attr( $s['btn_hover_text_color'] ) . '!important;' : '' ) : 'filter:brightness(1.1);' ?>}
    #cfg-wrap button[type=submit]:disabled{opacity:0.65;cursor:not-allowed;}
    select#cfg_treatment{height:100%;}
    /* Bubble radio group — used for the New/Existing Patient field */
    #cfg-wrap .cfg-bubble{position:relative;}
    #cfg-wrap .cfg-bubble:hover{border-color:<?= $pri ?>!important;background:<?= $pri ?>0a!important;}
    #cfg-wrap .cfg-bubble.is-active{background:<?= $pri ?>!important;color:#fff!important;border-color:<?= $pri ?>!important;}
    #cfg-wrap .cfg-bubble input[data-bubble-radio]:focus-visible + span{outline:2px solid <?= $pri ?>;outline-offset:2px;border-radius:2px;}
    /* Field error highlight: red border + tiny inline message under the field */
    #cfg-wrap .cfg-field-error input,#cfg-wrap .cfg-field-error select,#cfg-wrap .cfg-field-error textarea,#cfg-wrap .cfg-field-error .iti{border-color:#dc2626!important;box-shadow:0 0 0 3px rgba(220,38,38,.12)!important;}
    #cfg-wrap .cfg-field-error .iti input[type=tel]{border-color:#dc2626!important;}
    #cfg-wrap .cfg-field-msg{display:block;margin-top:.35rem;font-size:.75rem;color:#dc2626;font-weight:500;line-height:1.4;}
    @keyframes cfgShake{0%,100%{transform:translateX(0);}25%{transform:translateX(-6px);}50%{transform:translateX(6px);}75%{transform:translateX(-3px);}}
    #cfg-wrap .cfg-shake{animation:cfgShake .35s ease;}
    @media(max-width:600px){.cfg-row2{grid-template-columns:1fr !important;}#cfg-wrap .cfg-card{padding:1.25rem !important;}}
    </style>

    <div id="cfg-wrap" style="font-family:<?= esc_attr( $font['stack'] ) ?>;color:<?= $tc ?>;font-weight:<?= $nw ?>;line-height:1.6;">

    <?php if ( $s['show_hero'] === '1' ):
        $h_hc = esc_attr( $s['hero_heading_color'] ?: $tc );
        $h_sc = esc_attr( $s['hero_subtext_color']  ?: $mc );
    ?>
    <section style="background:<?= esc_attr( $s['hero_bg_color'] ) ?>;padding:<?= $tp ?> 1.5rem 3.5rem;text-align:center;">
        <div style="max-width:800px;margin:0 auto;">
            <?php if ( $s['hero_eyebrow'] ): ?><p style="margin:0 0 1rem;font-weight:<?= $bw ?>;color:<?= $h_sc ?>;font-size:0.75rem;text-transform:uppercase;letter-spacing:0.1em;"><?= esc_html( $s['hero_eyebrow'] ) ?></p><?php endif; ?>
            <?php if ( $s['hero_heading'] ): ?><h1 style="margin:0 0 1.25rem;font-size:clamp(1.75rem,5vw,3rem);font-weight:<?= $bw ?>;line-height:1.15;color:<?= $h_hc ?>;"><?= esc_html( $s['hero_heading'] ) ?></h1><?php endif; ?>
            <?php if ( $s['hero_subheading'] ): ?><p style="max-width:42rem;margin:0 auto;font-size:1.1rem;color:<?= $h_sc ?>;"><?= esc_html( $s['hero_subheading'] ) ?></p><?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <section style="<?= $embed ? '' : 'padding:'.($s['show_hero'] === '1' ? '3.5rem' : $tp).' 1.5rem 3.5rem;' ?>">
        <div style="<?= $embed ? '' : 'max-width:660px;margin:0 auto;' ?>">
            <div class="cfg-card" style="<?= $card_style ?>">
                <form id="cfg-form" novalidate>
                    <input type="hidden" id="cfg_nonce" value="<?= esc_attr( $nonce ) ?>"/>
                    <?php if ( $s['spam_honeypot'] === '1' ): ?>
                    <div style="display:none!important;visibility:hidden!important;position:absolute!important;left:-9999px!important;" aria-hidden="true">
                        <input type="text" name="cfg_hp_website" tabindex="-1" autocomplete="off" value=""/>
                    </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $s['spam_recaptcha_site'] ) ): ?>
                    <input type="hidden" id="cfg_recaptcha_token" name="cfg_recaptcha_token" value=""/>
                    <?php endif; ?>

                    <div class="cfg-row2" style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.25rem;">
                        <div>
                            <label for="cfg_firstName" style="<?= $label_style ?>">First Name <?php if ( $s['req_first_name'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                            <input id="cfg_firstName" name="firstName" type="text" <?= $s['req_first_name'] === '1' ? 'required' : '' ?> placeholder="Jane" style="<?= $input_style ?>"/>
                        </div>
                        <div>
                            <label for="cfg_lastName" style="<?= $label_style ?>">Last Name <?php if ( $s['req_last_name'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                            <input id="cfg_lastName" name="lastName" type="text" <?= $s['req_last_name'] === '1' ? 'required' : '' ?> placeholder="Smith" style="<?= $input_style ?>"/>
                        </div>
                    </div>
                    <div class="cfg-row2" style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.25rem;">
                        <div>
                            <label for="cfg_email" style="<?= $label_style ?>">Email <?php if ( $s['req_email'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                            <input id="cfg_email" name="email" type="email" <?= $s['req_email'] === '1' ? 'required' : '' ?> placeholder="jane@example.com" style="<?= $input_style ?>"/>
                        </div>
                        <div>
                            <label for="cfg_phone" style="<?= $label_style ?>">Phone <?php if ( $s['req_phone'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                            <input id="cfg_phone" name="phone" type="tel" <?= $s['req_phone'] === '1' ? 'required' : '' ?> placeholder="Phone number" style="<?= $input_style ?>"/>
                        </div>
                    </div>

                    <?php if ( $s['show_treatment'] === '1' ): ?>
                    <div style="margin-bottom:1.25rem;">
                        <label for="cfg_treatment" style="<?= $label_style ?>">Treatment Type <?php if ( $s['req_treatment'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                        <select id="cfg_treatment" name="treatment" <?= $s['req_treatment'] === '1' ? 'required' : '' ?> style="<?= $input_style ?>appearance:none;">
                            <option value="" disabled selected>Select a treatment…</option>
                            <?php foreach ( $treatments as $opt ): ?><option value="<?= esc_attr( $opt ) ?>"><?= esc_html( $opt ) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <?php if ( $s['show_patient_type'] === '1' ): ?>
                    <div id="cfg-patient-wrap" data-field-key="patient_type" style="margin-bottom:1.25rem;">
                        <span style="<?= $label_style ?>">Are you a new or existing patient? <?php if ( $s['req_patient_type'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></span>
                        <div class="cfg-bubble-group" role="radiogroup" aria-label="Patient type" style="display:flex;gap:0.75rem;flex-wrap:wrap;">
                            <?php foreach ( [ 'New patient', 'Existing patient' ] as $pt_opt ): ?>
                            <label class="cfg-bubble" style="flex:1;min-width:140px;display:flex;align-items:center;justify-content:center;gap:0.5rem;padding:0.75rem 1rem;border:1.5px solid <?= $bc ?>;border-radius:9999px;font-size:0.875rem;font-weight:<?= $bw ?>;color:<?= $tc ?>;background:<?= $bg ?>;cursor:pointer;transition:all 0.15s;user-select:none;">
                                <input type="radio" name="patient_type" value="<?= esc_attr( $pt_opt ) ?>" <?= $s['req_patient_type'] === '1' ? 'required' : '' ?> style="position:absolute;opacity:0;width:0;height:0;" data-bubble-radio/>
                                <span data-bubble-label><?= esc_html( $pt_opt ) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div id="cfg-error"   style="display:none;padding:0.75rem 1rem;background:#fef2f2;border:1px solid #fecaca;border-radius:<?= $ir ?>;color:#b91c1c;font-size:0.875rem;margin-bottom:1rem;"></div>
                    <div id="cfg-success" style="display:none;padding:0.75rem 1rem;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:<?= $ir ?>;color:#15803d;font-size:0.875rem;margin-bottom:1rem;"><?= esc_html( $s['success_msg'] ) ?></div>

                    <div style="display:flex;flex-direction:column;gap:0.875rem;">
                        <button type="submit" id="cfg-submit-btn" style="width:100%;padding:0.875rem 1.5rem;background:<?= $pri ?>;color:#fff;border:none;border-radius:<?= $br ?>;font-size:0.9rem;font-weight:<?= $bw ?>;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:0.5rem;font-family:inherit;transition:filter 0.15s;">
                            <?= cfg_icon( 'message', 16 ) ?>
                            <span id="cfg-submit-label"><?= esc_html( $s['btn_text'] ) ?></span>
                        </button>
                        <?php if ( $s['show_terms'] === '1' ): ?>
                        <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:pointer;">
                            <input id="cfg_terms" name="terms" type="checkbox" required style="margin-top:3px;width:1rem;height:1rem;flex-shrink:0;accent-color:<?= $pri ?>;"/>
                            <span style="color:<?= $mc ?>;font-size:0.75rem;line-height:1.6;"><?= esc_html( $s['terms_text'] ) ?></span>
                        </label>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <?php if ( $s['show_back_link'] === '1' && $s['back_link_url'] ): ?>
            <div style="margin-top:1.75rem;text-align:center;">
                <a href="<?= esc_url( $s['back_link_url'] ) ?>" style="color:<?= $mc ?>;font-size:0.875rem;text-decoration:none;" onmouseover="this.style.color='<?= $pri ?>'" onmouseout="this.style.color='<?= $mc ?>'"><?= esc_html( $s['back_link_text'] ) ?></a>
            </div>
            <?php endif; ?>
        </div>
    </section>
    </div>

    <script>
    (function(){
        var AJAX      = <?= wp_json_encode( admin_url( 'admin-ajax.php' ) ) ?>;
        var NONCE     = document.getElementById('cfg_nonce').value;
        var PHONE     = <?= wp_json_encode( $s['phone_number'] ) ?>;
        var BTN_TXT   = <?= wp_json_encode( $s['btn_text'] ) ?>;
        var REDIRECT  = <?= wp_json_encode( $s['success_redirect_url'] ) ?>;
        var HAS_TERMS = <?= $s['show_terms'] === '1' ? 'true' : 'false' ?>;
        var RC_KEY    = <?= wp_json_encode( $s['spam_recaptcha_site'] ) ?>;
        function utmRedirect(url) {
            var up = new URLSearchParams(window.location.search);
            var dest = url;
            ['utm_campaign','utm_medium','utm_content','utm_keyword','utm_term','gclid'].forEach(function(k){
                var v = up.get(k); if (v) dest += (dest.indexOf('?') >= 0 ? '&' : '?') + k + '=' + encodeURIComponent(v);
            });
            window.location.href = dest;
        }

        var form   = document.getElementById('cfg-form');
        var btn    = document.getElementById('cfg-submit-btn');
        var lbl    = document.getElementById('cfg-submit-label');
        var errBox = document.getElementById('cfg-error');
        var okBox  = document.getElementById('cfg-success');

        function showErr(msg){ errBox.textContent=msg; errBox.style.display='block'; okBox.style.display='none'; try{ errBox.scrollIntoView({behavior:'smooth',block:'center'}); }catch(e){} }
        function hideErr(){ errBox.style.display='none'; }

        // Per-field error helpers
        function fieldWrap(el){
            // Use the closest grid cell (.cfg-row2 > div) or the immediate parent div around label+input
            var p = el.parentNode;
            return (p && p.tagName === 'DIV') ? p : el;
        }
        function markFieldError(el, msg) {
            var wrap = fieldWrap(el);
            if (!wrap) return;
            wrap.classList.add('cfg-field-error');
            wrap.classList.remove('cfg-shake'); void wrap.offsetWidth; wrap.classList.add('cfg-shake');
            var msgEl = wrap.querySelector('.cfg-field-msg');
            if (!msgEl) { msgEl = document.createElement('span'); msgEl.className = 'cfg-field-msg'; wrap.appendChild(msgEl); }
            msgEl.textContent = msg;
        }
        function clearFieldError(el) {
            var wrap = fieldWrap(el);
            if (!wrap) return;
            wrap.classList.remove('cfg-field-error');
            var msgEl = wrap.querySelector('.cfg-field-msg');
            if (msgEl) msgEl.remove();
        }
        // Auto-clear errors as the user starts fixing them
        form.querySelectorAll('input,select,textarea').forEach(function(el){
            el.addEventListener('input',  function(){ clearFieldError(el); });
            el.addEventListener('change', function(){ clearFieldError(el); });
        });

        // Bubble radios (New / Existing patient) — reflect the selection with a CSS class
        // and clear the group's error state when any option is chosen.
        (function(){
            var bubbleWrap = form.querySelector('.cfg-bubble-group');
            if (!bubbleWrap) return;
            var radios = bubbleWrap.querySelectorAll('input[data-bubble-radio]');
            function syncBubbleActive(){
                radios.forEach(function(r){
                    var lbl = r.closest('.cfg-bubble');
                    if (!lbl) return;
                    lbl.classList.toggle('is-active', !!r.checked);
                });
            }
            radios.forEach(function(r){
                r.addEventListener('change', function(){
                    syncBubbleActive();
                    // Clear the field-error class on the surrounding wrap (id=cfg-patient-wrap)
                    var wrap = form.querySelector('#cfg-patient-wrap');
                    if (wrap) { wrap.classList.remove('cfg-field-error','cfg-shake'); var m=wrap.querySelector('.cfg-field-msg'); if (m) m.remove(); }
                });
            });
            syncBubbleActive();
        })();

        // Friendly label for a given input — uses the associated <label>, falls back to placeholder
        function fieldLabel(el) {
            var id = el.id;
            if (id) {
                var l = form.querySelector('label[for="'+id+'"]');
                if (l) return l.textContent.trim().replace(/\s*\*\s*$/, '');
            }
            if (el.placeholder) return el.placeholder;
            return 'This field';
        }

        var _up = new URLSearchParams(window.location.search);
        var _ss = {}; try { _ss = JSON.parse(sessionStorage.getItem('scad_tracking_params') || '{}'); } catch(e) {}
        function _getParam(k) { var v=''; _up.forEach(function(val,key){ if(key.toLowerCase()===k) v=val; }); return v||_ss[k]||''; }
        function doSubmit(token) {
            if (RC_KEY) {
                var tf = document.getElementById('cfg_recaptcha_token');
                if (tf) tf.value = token || '';
            }
            var hp = form.querySelector('[name="cfg_hp_website"]');
            var payload = {
                action:             'cfg_submit',
                cfg_nonce:          NONCE,
                cfg_hp:             hp ? hp.value : '',
                cfg_rc:             (RC_KEY && document.getElementById('cfg_recaptcha_token')) ? document.getElementById('cfg_recaptcha_token').value : '',
                firstName:          (form.querySelector('[name="firstName"]') || {}).value || '',
                lastName:           (form.querySelector('[name="lastName"]')  || {}).value || '',
                email:              (form.querySelector('[name="email"]')     || {}).value || '',
                phone:              (form.querySelector('[name="phone"]')     || {}).value || '',
                treatment:          (form.querySelector('[name="treatment"]') || {value:''}).value || '',
                patient_type:       (form.querySelector('[name="patient_type"]:checked') || {value:''}).value || '',
                utmcampaign_custom: _getParam('utmcampaign_custom'),
                utmmedium_custom:   _getParam('utmmedium_custom'),
                utmcontent_custom:  _getParam('utmcontent_custom'),
                utmkeyword_custom:  _getParam('utmkeyword_custom'),
                utmterm_custom:     _getParam('utmterm_custom'),
                gclid_custom:       _getParam('gclid_custom'),
                cfg_landing:        <?= cfg_landing_url_js( 'contact' ) ?>,
                src:                (function(){try{return sessionStorage.getItem('lead_src')||'';}catch(e){return '';}})()
            };
            btn.disabled = true; lbl.textContent = 'Sending\u2026';
            <?= cfg_fresh_nonce_js() ?>
            window.cfgFreshNonce(AJAX, 'cfg_submit', NONCE).then(function(n){
                payload.cfg_nonce = n;
                return fetch(AJAX, {
                    method:  'POST',
                    headers: {'Content-Type':'application/x-www-form-urlencoded'},
                    body:    Object.keys(payload).map(k=>encodeURIComponent(k)+'='+encodeURIComponent(payload[k])).join('&')
                });
            })
            .then(function(r){ return r.json(); })
            .then(function(d){
                btn.disabled=false; lbl.textContent=BTN_TXT;
                if (d.success) {
                    cfgTrContact('complete','');
                    if (REDIRECT) { utmRedirect(REDIRECT); }
                    else { form.reset(); okBox.style.display='block'; }
                } else { showErr(d.data||'Submission failed. Please try again.'); }
            })
            .catch(function(){ btn.disabled=false; lbl.textContent=BTN_TXT; showErr('Something went wrong. Please call us at '+PHONE+'.'); });
        }

        form.addEventListener('submit', function(e){
            e.preventDefault(); hideErr();
            var invalid = [];

            // 1) Required field check (skip checkboxes; skip radios — they're validated as a group below; terms handled separately)
            form.querySelectorAll('input[required],select[required],textarea[required]').forEach(function(el){
                if (el.type === 'checkbox' || el.type === 'radio') return;
                clearFieldError(el);
                if (!el.value.trim()) { markFieldError(el, fieldLabel(el) + ' is required.'); invalid.push(el); }
            });

            // 1b) Required radio groups — must have at least one option checked
            var seenRadioGroups = {};
            form.querySelectorAll('input[type="radio"][required]').forEach(function(r){
                if (seenRadioGroups[r.name]) return;
                seenRadioGroups[r.name] = true;
                var anyChecked = !!form.querySelector('input[type="radio"][name="'+r.name+'"]:checked');
                if (anyChecked) return;
                // Prefer the wrapping container (e.g. #cfg-patient-wrap) for the error visual
                var wrap = r.closest('[data-field-key]') || r.closest('.cfg-bubble-group') || r.parentNode;
                if (!wrap) return;
                wrap.classList.add('cfg-field-error');
                wrap.classList.remove('cfg-shake'); void wrap.offsetWidth; wrap.classList.add('cfg-shake');
                if (!wrap.querySelector('.cfg-field-msg')) {
                    var m = document.createElement('span');
                    m.className = 'cfg-field-msg';
                    m.textContent = r.name === 'patient_type'
                        ? 'Please select whether you are a new or existing patient.'
                        : 'Please select an option.';
                    wrap.appendChild(m);
                }
                invalid.push(r);
            });

            // 2) Email format
            var emEl = form.querySelector('input[type="email"]');
            if (emEl && emEl.value.trim() && invalid.indexOf(emEl) === -1) {
                clearFieldError(emEl);
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emEl.value.trim())) {
                    markFieldError(emEl, 'Please enter a valid email address (e.g. you@example.com).');
                    invalid.push(emEl);
                }
            }

            // 3) Phone format — country-specific via intl-tel-input
            var phEl = form.querySelector('input[type="tel"]');
            if (phEl && phEl.value.trim() && invalid.indexOf(phEl) === -1 && !window.cfgPhoneValid(phEl)) {
                clearFieldError(phEl);
                markFieldError(phEl, 'Please enter a valid phone number for the selected country.');
                invalid.push(phEl);
            }

            // 4) Terms checkbox
            if (HAS_TERMS) {
                var terms = form.querySelector('[name="terms"]');
                if (!terms || !terms.checked) {
                    if (terms) markFieldError(terms, 'You must agree to the terms before submitting.');
                    if (terms) invalid.push(terms);
                }
            }

            if (invalid.length) {
                showErr(invalid.length === 1 ? 'Please fix the highlighted field below.' : 'Please fix the ' + invalid.length + ' highlighted fields below.');
                try { invalid[0].focus({preventScroll:true}); invalid[0].scrollIntoView({behavior:'smooth',block:'center'}); } catch(e) {}
                return;
            }

            if (RC_KEY && typeof grecaptcha !== 'undefined') {
                grecaptcha.ready(function(){ grecaptcha.execute(RC_KEY,{action:'submit'}).then(doSubmit); });
            } else { doSubmit(''); }
        });

        /* ── Conversion tracking ── */
        var _cfgSidContact = sessionStorage.getItem('cfg_sid_contact') || (function(){ var id=Math.random().toString(36).slice(2)+Date.now().toString(36); sessionStorage.setItem('cfg_sid_contact',id); return id; })();
        function cfgTrContact(ev,sk){ var fd=new FormData(); fd.append('action','cfg_track'); fd.append('form_type','contact'); fd.append('event_type',ev); fd.append('step_key',sk||''); fd.append('session_id',_cfgSidContact); fd.append('page_id',<?= cfg_page_id_js() ?>); fd.append('page_url',location.href.split('#')[0]); fetch(AJAX,{method:'POST',body:fd}).catch(function(){}); }
        if (!sessionStorage.getItem('cfg_v_contact')) { sessionStorage.setItem('cfg_v_contact','1'); cfgTrContact('view',''); }
        var _cfgContactStarted=false;
        form.addEventListener('focusin',function(){ if(!_cfgContactStarted){_cfgContactStarted=true;cfgTrContact('start','');} },true);
    })();
    </script>
    <?php
    return ob_get_clean();
}

// ═══════════════════════════════════════════════════════════════
//  SHORTCODE: [contact_form_embed] — form card only, no hero/wrapper
// ═══════════════════════════════════════════════════════════════
add_shortcode( 'contact_form_embed', 'cfg_embed_shortcode' );

function cfg_embed_shortcode() {
    return cfg_shortcode( [], true );
}

function cfg_embed_shortcode_OLD_UNUSED() {
    $s    = cfg_get();
    $font = cfg_font_setup( $s );

    $cr  = absint( $s['card_radius'] )  . 'px';
    $ir  = absint( $s['input_radius'] ) . 'px';
    $br  = absint( $s['btn_radius']   ) . 'px';
    $pri = esc_attr( $s['primary_color'] );
    $bg  = esc_attr( $s['bg_color'] );
    $tc  = esc_attr( $s['text_color'] );
    $mc  = esc_attr( $s['muted_color'] );
    $bc  = esc_attr( $s['border_color'] );
    $bw  = esc_attr( $s['font_weight_bold'] );
    $nw  = esc_attr( $s['font_weight_normal'] );

    $card_style  = "background:{$bg};border-radius:{$cr};padding:2rem 2.5rem;box-sizing:border-box;";
    if ( $s['card_border'] === '1' ) $card_style .= "border:1px solid {$bc};";
    if ( $s['card_shadow'] === '1' ) $card_style .= "box-shadow:0 4px 24px rgba(0,0,0,0.08);";

    $input_style = "width:100%;padding:0.75rem 1rem;border:1px solid {$bc};border-radius:{$ir};font-size:0.875rem;background:{$bg};color:{$tc};box-sizing:border-box;font-family:inherit;";
    $label_style = "display:block;margin-bottom:0.5rem;font-weight:{$bw};color:{$tc};font-size:0.875rem;";

    $treatments = array_filter( array_map( 'trim', explode( "\n", $s['treatment_options'] ) ) );
    $nonce      = wp_create_nonce( 'cfg_submit' );

    ob_start();
    if ( $font['url'] ) echo '<link rel="stylesheet" href="' . esc_url( $font['url'] ) . '"/>';
    echo cfg_recaptcha_script( $s['spam_recaptcha_site'] );
    ?>
    <style>
    #cfge-wrap *{box-sizing:border-box;}
    #cfge-wrap input:focus,#cfge-wrap select:focus{outline:none;box-shadow:0 0 0 3px <?= $pri ?>33;border-color:<?= $pri ?> !important;}
    #cfge-wrap button[type=submit]:hover{<?= $s['btn_hover_bg_color'] ? 'background:' . esc_attr( $s['btn_hover_bg_color'] ) . '!important;' . ( $s['btn_hover_text_color'] ? 'color:' . esc_attr( $s['btn_hover_text_color'] ) . '!important;' : '' ) : 'filter:brightness(1.1);' ?>}
    #cfge-wrap button[type=submit]:disabled{opacity:0.65;cursor:not-allowed;}
    select#cfge_treatment{height:100%;}
    @media(max-width:600px){.cfge-row2{grid-template-columns:1fr !important;}#cfge-wrap .cfge-card{padding:1.25rem !important;}}
    </style>

    <div id="cfge-wrap" style="font-family:<?= esc_attr( $font['stack'] ) ?>;color:<?= $tc ?>;font-weight:<?= $nw ?>;line-height:1.6;">
        <div class="cfge-card" style="<?= $card_style ?>">
            <form id="cfge-form" novalidate>
                <input type="hidden" id="cfge_nonce" value="<?= esc_attr( $nonce ) ?>"/>
                <?php if ( $s['spam_honeypot'] === '1' ): ?>
                <div style="display:none!important;visibility:hidden!important;position:absolute!important;left:-9999px!important;" aria-hidden="true">
                    <input type="text" name="cfg_hp_website" tabindex="-1" autocomplete="off" value=""/>
                </div>
                <?php endif; ?>
                <?php if ( ! empty( $s['spam_recaptcha_site'] ) ): ?>
                <input type="hidden" id="cfge_recaptcha_token" name="cfge_recaptcha_token" value=""/>
                <?php endif; ?>

                <div class="cfge-row2" style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.25rem;">
                    <div>
                        <label for="cfge_firstName" style="<?= $label_style ?>">First Name <?php if ( $s['req_first_name'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                        <input id="cfge_firstName" name="firstName" type="text" <?= $s['req_first_name'] === '1' ? 'required' : '' ?> placeholder="Jane" style="<?= $input_style ?>"/>
                    </div>
                    <div>
                        <label for="cfge_lastName" style="<?= $label_style ?>">Last Name <?php if ( $s['req_last_name'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                        <input id="cfge_lastName" name="lastName" type="text" <?= $s['req_last_name'] === '1' ? 'required' : '' ?> placeholder="Smith" style="<?= $input_style ?>"/>
                    </div>
                </div>
                <div class="cfge-row2" style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.25rem;">
                    <div>
                        <label for="cfge_email" style="<?= $label_style ?>">Email <?php if ( $s['req_email'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                        <input id="cfge_email" name="email" type="email" <?= $s['req_email'] === '1' ? 'required' : '' ?> placeholder="jane@example.com" style="<?= $input_style ?>"/>
                    </div>
                    <div>
                        <label for="cfge_phone" style="<?= $label_style ?>">Phone <?php if ( $s['req_phone'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                        <input id="cfge_phone" name="phone" type="tel" <?= $s['req_phone'] === '1' ? 'required' : '' ?> placeholder="Phone number" style="<?= $input_style ?>"/>
                    </div>
                </div>

                <?php if ( $s['show_treatment'] === '1' ): ?>
                <div style="margin-bottom:1.25rem;">
                    <label for="cfge_treatment" style="<?= $label_style ?>">Treatment Type <?php if ( $s['req_treatment'] === '1' ): ?><span style="color:<?= $pri ?>">*</span><?php endif; ?></label>
                    <select id="cfge_treatment" name="treatment" <?= $s['req_treatment'] === '1' ? 'required' : '' ?> style="<?= $input_style ?>appearance:none;">
                        <option value="" disabled selected>Select a treatment…</option>
                        <?php foreach ( $treatments as $opt ): ?><option value="<?= esc_attr( $opt ) ?>"><?= esc_html( $opt ) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div id="cfge-error"   style="display:none;padding:0.75rem 1rem;background:#fef2f2;border:1px solid #fecaca;border-radius:<?= $ir ?>;color:#b91c1c;font-size:0.875rem;margin-bottom:1rem;"></div>
                <div id="cfge-success" style="display:none;padding:0.75rem 1rem;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:<?= $ir ?>;color:#15803d;font-size:0.875rem;margin-bottom:1rem;"><?= esc_html( $s['success_msg'] ) ?></div>

                <div style="display:flex;flex-direction:column;gap:0.875rem;">
                    <button type="submit" id="cfge-submit-btn" style="width:100%;padding:0.875rem 1.5rem;background:<?= $pri ?>;color:#fff;border:none;border-radius:<?= $br ?>;font-size:0.9rem;font-weight:<?= $bw ?>;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:0.5rem;font-family:inherit;transition:filter 0.15s;">
                        <?= cfg_icon( 'message', 16 ) ?>
                        <span id="cfge-submit-label"><?= esc_html( $s['btn_text'] ) ?></span>
                    </button>
                    <?php if ( $s['show_terms'] === '1' ): ?>
                    <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:pointer;">
                        <input id="cfge_terms" name="terms" type="checkbox" required style="margin-top:3px;width:1rem;height:1rem;flex-shrink:0;accent-color:<?= $pri ?>;"/>
                        <span style="color:<?= $mc ?>;font-size:0.75rem;line-height:1.6;"><?= esc_html( $s['terms_text'] ) ?></span>
                    </label>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function(){
        var AJAX      = <?= wp_json_encode( admin_url( 'admin-ajax.php' ) ) ?>;
        var NONCE     = document.getElementById('cfge_nonce').value;
        var PHONE     = <?= wp_json_encode( $s['phone_number'] ) ?>;
        var BTN_TXT   = <?= wp_json_encode( $s['btn_text'] ) ?>;
        var REDIRECT  = <?= wp_json_encode( $s['success_redirect_url'] ) ?>;
        var HAS_TERMS = <?= $s['show_terms'] === '1' ? 'true' : 'false' ?>;
        var RC_KEY    = <?= wp_json_encode( $s['spam_recaptcha_site'] ) ?>;

        var form   = document.getElementById('cfge-form');
        var btn    = document.getElementById('cfge-submit-btn');
        var lbl    = document.getElementById('cfge-submit-label');
        var errBox = document.getElementById('cfge-error');
        var okBox  = document.getElementById('cfge-success');

        function showErr(msg){ errBox.textContent=msg; errBox.style.display='block'; okBox.style.display='none'; }
        function hideErr(){ errBox.style.display='none'; }

        var _up = new URLSearchParams(window.location.search);
        var _ss = {}; try { _ss = JSON.parse(sessionStorage.getItem('scad_tracking_params') || '{}'); } catch(e) {}
        function _getParam(k) { var v=''; _up.forEach(function(val,key){ if(key.toLowerCase()===k) v=val; }); return v||_ss[k]||''; }
        function doSubmit(token) {
            if (RC_KEY) { var tf = document.getElementById('cfge_recaptcha_token'); if (tf) tf.value = token||''; }
            var hp = form.querySelector('[name="cfg_hp_website"]');
            var payload = {
                action:             'cfg_submit',
                cfg_nonce:          NONCE,
                cfg_hp:             hp ? hp.value : '',
                cfg_rc:             (RC_KEY && document.getElementById('cfge_recaptcha_token')) ? document.getElementById('cfge_recaptcha_token').value : '',
                firstName:          (form.querySelector('[name="firstName"]') || {}).value || '',
                lastName:           (form.querySelector('[name="lastName"]')  || {}).value || '',
                email:              (form.querySelector('[name="email"]')     || {}).value || '',
                phone:              (form.querySelector('[name="phone"]')     || {}).value || '',
                treatment:          (form.querySelector('[name="treatment"]') || {value:''}).value || '',
                utmcampaign_custom: _getParam('utmcampaign_custom'),
                utmmedium_custom:   _getParam('utmmedium_custom'),
                utmcontent_custom:  _getParam('utmcontent_custom'),
                utmkeyword_custom:  _getParam('utmkeyword_custom'),
                utmterm_custom:     _getParam('utmterm_custom'),
                gclid_custom:       _getParam('gclid_custom'),
                cfg_landing:        <?= cfg_landing_url_js( 'contact' ) ?>,
                src:                (function(){try{return sessionStorage.getItem('lead_src')||'';}catch(e){return '';}})()
            };
            btn.disabled = true; lbl.textContent = 'Sending\u2026';
            <?= cfg_fresh_nonce_js() ?>
            window.cfgFreshNonce(AJAX, 'cfg_submit', NONCE).then(function(n){
                payload.cfg_nonce = n;
                return fetch(AJAX, {
                    method:  'POST',
                    headers: {'Content-Type':'application/x-www-form-urlencoded'},
                    body:    Object.keys(payload).map(k=>encodeURIComponent(k)+'='+encodeURIComponent(payload[k])).join('&')
                });
            })
            .then(function(r){ return r.json(); })
            .then(function(d){
                btn.disabled=false; lbl.textContent=BTN_TXT;
                if (d.success) {
                    if (REDIRECT) { utmRedirect(REDIRECT); }
                    else { form.reset(); okBox.style.display='block'; }
                } else { showErr(d.data||'Submission failed. Please try again.'); }
            })
            .catch(function(){ btn.disabled=false; lbl.textContent=BTN_TXT; showErr('Something went wrong. Please call us at '+PHONE+'.'); });
        }

        form.addEventListener('submit', function(e){
            e.preventDefault(); hideErr();
            var reqEls = form.querySelectorAll('input[required],select[required],textarea[required]');
            for (var ri=0; ri<reqEls.length; ri++) { if (!reqEls[ri].value.trim()) { showErr('Please fill in all required fields.'); reqEls[ri].focus(); return; } }
            var phEl = form.querySelector('input[type="tel"]');
            if (phEl && !window.cfgPhoneValid(phEl)) { showErr('Please enter a valid phone number.'); return; }
            if (HAS_TERMS) {
                var terms = form.querySelector('[name="terms"]');
                if (!terms||!terms.checked){ showErr('Please agree to the terms before submitting.'); return; }
            }
            if (RC_KEY && typeof grecaptcha !== 'undefined') {
                grecaptcha.ready(function(){ grecaptcha.execute(RC_KEY,{action:'submit'}).then(doSubmit); });
            } else { doSubmit(''); }
        });
    })();
    </script>
    <?php
    return ob_get_clean();
}

// ═══════════════════════════════════════════════════════════════
//  SHORTCODE: [booking_method_ghl]
// ═══════════════════════════════════════════════════════════════
add_shortcode( 'booking_method_ghl', 'cfg_booking_method_shortcode' );

function cfg_booking_method_shortcode() {
    $s    = cfg_get();
    $font = cfg_font_setup( $s );

    $cr  = absint( $s['card_radius'] )  . 'px';
    $ir  = absint( $s['input_radius'] ) . 'px';
    $br  = absint( $s['btn_radius']   ) . 'px';
    $pri = esc_attr( $s['primary_color'] );
    $bg  = esc_attr( $s['bg_color'] );
    $tc  = esc_attr( $s['text_color'] );
    $mc  = esc_attr( $s['muted_color'] );
    $bc  = esc_attr( $s['border_color'] );
    $bw  = esc_attr( $s['font_weight_bold'] );
    $nw  = esc_attr( $s['font_weight_normal'] );

    $tp        = floatval( $s['page_top_padding'] ?: 7 ) . 'rem';
    $card_base = "background:{$bg};border-radius:{$cr};padding:2.5rem;display:flex;flex-direction:column;align-items:center;text-align:center;";
    if ( $s['card_border'] === '1' ) $card_base .= "border:1px solid {$bc};";
    if ( $s['card_shadow'] === '1' ) $card_base .= "box-shadow:0 4px 24px rgba(0,0,0,0.08);";

    ob_start();
    if ( $font['url'] ) echo '<link rel="stylesheet" href="' . esc_url( $font['url'] ) . '"/>';
    ?>
    <style>
    #cfg-bm-wrap *{box-sizing:border-box;}
    .cfg-bm-card{transition:box-shadow 0.2s;}
    .cfg-bm-card:hover{box-shadow:0 8px 32px rgba(0,0,0,0.13)!important;}
    @media(max-width:640px){.cfg-bm-grid{grid-template-columns:1fr!important;}}
    @media(min-width:641px) and (max-width:900px){.cfg-bm-grid{grid-template-columns:1fr 1fr!important;}}
    </style>

    <div id="cfg-bm-wrap" style="font-family:<?= esc_attr( $font['stack'] ) ?>;color:<?= $tc ?>;font-weight:<?= $nw ?>;line-height:1.6;">

    <?php if ( $s['bm_show_hero'] === '1' ):
        $bm_hc = esc_attr( $s['bm_hero_heading_color'] ?: $tc );
        $bm_sc = esc_attr( $s['bm_hero_subtext_color']  ?: $mc );
    ?>
    <section style="background:<?= esc_attr( $s['bm_hero_bg_color'] ) ?>;padding:<?= $tp ?> 1.5rem 3.5rem;text-align:center;">
        <div style="max-width:800px;margin:0 auto;">
            <?php if ( $s['bm_hero_eyebrow'] ): ?><p style="margin:0 0 1rem;font-weight:<?= $bw ?>;color:<?= $bm_sc ?>;font-size:0.75rem;text-transform:uppercase;letter-spacing:0.1em;"><?= esc_html( $s['bm_hero_eyebrow'] ) ?></p><?php endif; ?>
            <?php if ( $s['bm_hero_heading'] ): ?><h1 style="margin:0 0 1.25rem;font-size:clamp(1.75rem,5vw,3rem);font-weight:<?= $bw ?>;line-height:1.15;color:<?= $bm_hc ?>;"><?= esc_html( $s['bm_hero_heading'] ) ?></h1><?php endif; ?>
            <?php if ( $s['bm_hero_subheading'] ): ?><p style="max-width:42rem;margin:0 auto;font-size:1.1rem;color:<?= $bm_sc ?>;"><?= esc_html( $s['bm_hero_subheading'] ) ?></p><?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php
    $bm_card_count = 2 + ( $s['bm_show_card3'] === '1' ? 1 : 0 ) + ( $s['bm_show_card4'] === '1' ? 1 : 0 );
    $bm_cols = $bm_card_count === 4 ? '1fr 1fr 1fr 1fr' : ( $bm_card_count === 3 ? '1fr 1fr 1fr' : '1fr 1fr' );
    $bm_max  = $bm_card_count === 4 ? '1200px' : ( $bm_card_count === 3 ? '960px' : '800px' );
    ?>
    <section style="padding:<?= $s['bm_show_hero'] === '1' ? '3.5rem' : $tp ?> 1.5rem 3.5rem;">
        <div style="max-width:<?= $bm_max ?>;margin:0 auto;">
            <div class="cfg-bm-grid" style="display:grid;grid-template-columns:<?= $bm_cols ?>;gap:2rem;">

                <!-- Card 1 -->
                <div class="cfg-bm-card" style="<?= $card_base ?>">
                    <div style="display:flex;justify-content:center;align-items:center;background:<?= $pri ?>1a;border-radius:50%;width:64px;height:64px;margin-bottom:1.5rem;color:<?= $pri ?>;">
                        <?= cfg_icon( esc_attr( $s['bm_card1_icon'] ), 28 ) ?>
                    </div>
                    <?php if ( $s['bm_card1_eyebrow'] ): ?>
                    <p style="margin:0 0 0.5rem;font-weight:<?= $bw ?>;color:<?= $mc ?>;font-size:0.7rem;text-transform:uppercase;letter-spacing:0.1em;"><?= esc_html( $s['bm_card1_eyebrow'] ) ?></p>
                    <?php endif; ?>
                    <h2 style="margin:0 0 0.75rem;font-size:1.375rem;font-weight:<?= $bw ?>;color:<?= $tc ?>;"><?= esc_html( $s['bm_card1_heading'] ) ?></h2>
                    <p style="margin:0 0 2rem;font-size:0.9rem;color:<?= $mc ?>;flex:1;"><?= esc_html( $s['bm_card1_body'] ) ?></p>
                    <a href="<?= esc_attr( $s['bm_card1_btn_url'] ) ?>" style="display:inline-flex;align-items:center;justify-content:center;gap:0.5rem;width:100%;padding:0.875rem 1rem;background:<?= $pri ?>;color:#fff;border-radius:<?= $br ?>;font-size:0.875rem;font-weight:<?= $bw ?>;text-decoration:none;transition:filter 0.15s;" onmouseover="this.style.filter='brightness(1.1)'" onmouseout="this.style.filter=''">
                        <?= cfg_icon( esc_attr( $s['bm_card1_icon'] ), 16 ) ?>
                        <?= esc_html( $s['bm_card1_btn_text'] ) ?>
                    </a>
                </div>

                <!-- Card 2 -->
                <div class="cfg-bm-card" style="<?= $card_base ?>">
                    <div style="display:flex;justify-content:center;align-items:center;background:<?= $pri ?>1a;border-radius:50%;width:64px;height:64px;margin-bottom:1.5rem;color:<?= $pri ?>;">
                        <?= cfg_icon( esc_attr( $s['bm_card2_icon'] ), 28 ) ?>
                    </div>
                    <?php if ( $s['bm_card2_eyebrow'] ): ?>
                    <p style="margin:0 0 0.5rem;font-weight:<?= $bw ?>;color:<?= $mc ?>;font-size:0.7rem;text-transform:uppercase;letter-spacing:0.1em;"><?= esc_html( $s['bm_card2_eyebrow'] ) ?></p>
                    <?php endif; ?>
                    <h2 style="margin:0 0 0.75rem;font-size:1.375rem;font-weight:<?= $bw ?>;color:<?= $tc ?>;"><?= esc_html( $s['bm_card2_heading'] ) ?></h2>
                    <p style="margin:0 0 2rem;font-size:0.9rem;color:<?= $mc ?>;flex:1;"><?= esc_html( $s['bm_card2_body'] ) ?></p>
                    <a href="<?= esc_url( $s['bm_card2_btn_url'] ) ?>" style="display:inline-flex;align-items:center;justify-content:center;gap:0.5rem;width:100%;padding:0.875rem 1rem;background:<?= $pri ?>;color:#fff;border-radius:<?= $br ?>;font-size:0.875rem;font-weight:<?= $bw ?>;text-decoration:none;transition:filter 0.15s;" onmouseover="this.style.filter='brightness(1.1)'" onmouseout="this.style.filter=''">
                        <?= cfg_icon( esc_attr( $s['bm_card2_icon'] ), 16 ) ?>
                        <?= esc_html( $s['bm_card2_btn_text'] ) ?>
                    </a>
                </div>

                <?php if ( $s['bm_show_card3'] === '1' ): ?>
                <!-- Card 3 -->
                <div class="cfg-bm-card" style="<?= $card_base ?>">
                    <div style="display:flex;justify-content:center;align-items:center;background:<?= $pri ?>1a;border-radius:50%;width:64px;height:64px;margin-bottom:1.5rem;color:<?= $pri ?>;">
                        <?= cfg_icon( esc_attr( $s['bm_card3_icon'] ), 28 ) ?>
                    </div>
                    <?php if ( $s['bm_card3_eyebrow'] ): ?>
                    <p style="margin:0 0 0.5rem;font-weight:<?= $bw ?>;color:<?= $mc ?>;font-size:0.7rem;text-transform:uppercase;letter-spacing:0.1em;"><?= esc_html( $s['bm_card3_eyebrow'] ) ?></p>
                    <?php endif; ?>
                    <h2 style="margin:0 0 0.75rem;font-size:1.375rem;font-weight:<?= $bw ?>;color:<?= $tc ?>;"><?= esc_html( $s['bm_card3_heading'] ) ?></h2>
                    <p style="margin:0 0 2rem;font-size:0.9rem;color:<?= $mc ?>;flex:1;"><?= esc_html( $s['bm_card3_body'] ) ?></p>
                    <?php if ( $s['bm_card3_btn_url'] ): ?>
                    <a href="<?= esc_url( $s['bm_card3_btn_url'] ) ?>" style="display:inline-flex;align-items:center;justify-content:center;gap:0.5rem;width:100%;padding:0.875rem 1rem;background:<?= $pri ?>;color:#fff;border-radius:<?= $br ?>;font-size:0.875rem;font-weight:<?= $bw ?>;text-decoration:none;transition:filter 0.15s;" onmouseover="this.style.filter='brightness(1.1)'" onmouseout="this.style.filter=''">
                        <?= cfg_icon( esc_attr( $s['bm_card3_icon'] ), 16 ) ?>
                        <?= esc_html( $s['bm_card3_btn_text'] ) ?>
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if ( $s['bm_show_card4'] === '1' ): ?>
                <!-- Card 4 -->
                <div class="cfg-bm-card" style="<?= $card_base ?>">
                    <div style="display:flex;justify-content:center;align-items:center;background:<?= $pri ?>1a;border-radius:50%;width:64px;height:64px;margin-bottom:1.5rem;color:<?= $pri ?>;">
                        <?= cfg_icon( esc_attr( $s['bm_card4_icon'] ), 28 ) ?>
                    </div>
                    <?php if ( $s['bm_card4_eyebrow'] ): ?>
                    <p style="margin:0 0 0.5rem;font-weight:<?= $bw ?>;color:<?= $mc ?>;font-size:0.7rem;text-transform:uppercase;letter-spacing:0.1em;"><?= esc_html( $s['bm_card4_eyebrow'] ) ?></p>
                    <?php endif; ?>
                    <h2 style="margin:0 0 0.75rem;font-size:1.375rem;font-weight:<?= $bw ?>;color:<?= $tc ?>;"><?= esc_html( $s['bm_card4_heading'] ) ?></h2>
                    <p style="margin:0 0 2rem;font-size:0.9rem;color:<?= $mc ?>;flex:1;"><?= esc_html( $s['bm_card4_body'] ) ?></p>
                    <?php if ( $s['bm_card4_btn_url'] ): ?>
                    <a href="<?= esc_url( $s['bm_card4_btn_url'] ) ?>" style="display:inline-flex;align-items:center;justify-content:center;gap:0.5rem;width:100%;padding:0.875rem 1rem;background:<?= $pri ?>;color:#fff;border-radius:<?= $br ?>;font-size:0.875rem;font-weight:<?= $bw ?>;text-decoration:none;transition:filter 0.15s;" onmouseover="this.style.filter='brightness(1.1)'" onmouseout="this.style.filter=''">
                        <?= cfg_icon( esc_attr( $s['bm_card4_icon'] ), 16 ) ?>
                        <?= esc_html( $s['bm_card4_btn_text'] ) ?>
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            </div>
        </div>
    </section>

    <?php if ( $s['bm_show_cta'] === '1' ): ?>
    <section style="background:<?= esc_attr( $s['bm_cta_bg_color'] ) ?>;padding:4rem 1.5rem;text-align:center;">
        <div style="max-width:600px;margin:0 auto;">
            <h2 style="margin:0 0 1rem;font-size:clamp(1.5rem,4vw,2.25rem);font-weight:<?= $bw ?>;color:#fff;"><?= esc_html( $s['bm_cta_heading'] ) ?></h2>
            <p style="margin:0 0 2.5rem;font-size:1.05rem;color:rgba(255,255,255,0.8);"><?= esc_html( $s['bm_cta_body'] ) ?></p>
            <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:1rem;">
                <?php if ( $s['bm_cta_btn1_text'] && $s['bm_cta_btn1_url'] ): ?>
                <a href="<?= esc_url( $s['bm_cta_btn1_url'] ) ?>" style="display:inline-flex;align-items:center;gap:0.5rem;padding:0.875rem 2rem;background:#fff;color:<?= esc_attr( $s['bm_cta_bg_color'] ) ?>;border-radius:<?= $br ?>;font-size:0.875rem;font-weight:<?= $bw ?>;text-decoration:none;transition:opacity 0.15s;" onmouseover="this.style.opacity='0.9'" onmouseout="this.style.opacity='1'">
                    <?= esc_html( $s['bm_cta_btn1_text'] ) ?> <?= cfg_icon( 'arrow', 16 ) ?>
                </a>
                <?php endif; ?>
                <?php if ( $s['bm_cta_btn2_text'] && $s['bm_cta_btn2_url'] ): ?>
                <a href="<?= esc_attr( $s['bm_cta_btn2_url'] ) ?>" style="display:inline-flex;align-items:center;gap:0.5rem;padding:0.875rem 2rem;color:rgba(255,255,255,0.75);border-radius:<?= $br ?>;font-size:0.875rem;font-weight:<?= $bw ?>;text-decoration:none;border:1px solid rgba(255,255,255,0.3);transition:color 0.15s;" onmouseover="this.style.color='#fff'" onmouseout="this.style.color='rgba(255,255,255,0.75)'">
                    <?= cfg_icon( 'phone', 16 ) ?>
                    <?= esc_html( $s['bm_cta_btn2_text'] ) ?>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    </div>
    <?php
    return ob_get_clean();
}

// ═══════════════════════════════════════════════════════════════
//  SHORTCODE: [thank_you_ghl]
// ═══════════════════════════════════════════════════════════════
add_shortcode( 'thank_you_ghl', 'cfg_thank_you_shortcode' );

function cfg_thank_you_shortcode() {
    $s    = cfg_get();
    $font = cfg_font_setup( $s );

    $pri = esc_attr( $s['primary_color'] );
    $tc  = esc_attr( $s['text_color'] );
    $mc  = esc_attr( $s['muted_color'] );
    $bw  = esc_attr( $s['font_weight_bold'] );
    $nw  = esc_attr( $s['font_weight_normal'] );
    $bg  = esc_attr( $s['ty_bg_color'] );
    $tp  = floatval( $s['page_top_padding'] ?: 7 ) . 'rem';

    // Social icon
    $social_icons = [
        'instagram' => 'instagram', 'facebook' => 'facebook',
        'tiktok' => 'tiktok', 'youtube' => 'youtube', 'x' => 'x',
    ];
    $soc_icon = $social_icons[ $s['ty_social_platform'] ] ?? 'instagram';

    ob_start();
    if ( $font['url'] ) echo '<link rel="stylesheet" href="' . esc_url( $font['url'] ) . '"/>';
    ?>
    <style>
    #cfg-ty-wrap *{box-sizing:border-box;}
    @media(max-width:768px){.cfg-ty-grid{grid-template-columns:1fr!important;} .cfg-ty-img{display:none!important;}}
    </style>

    <div id="cfg-ty-wrap" style="background:<?= $bg ?>;font-family:<?= esc_attr( $font['stack'] ) ?>;color:<?= $tc ?>;font-weight:<?= $nw ?>;line-height:1.6;">
        <div class="cfg-ty-grid" style="display:grid;grid-template-columns:<?= $s['ty_show_image'] === '1' ? '1fr 1fr' : '1fr' ?>;align-items:center;gap:4rem;max-width:1100px;margin:0 auto;padding:<?= $tp ?> 2rem 6rem;">

            <!-- Left: Text -->
            <div>
                <?php if ( $s['ty_eyebrow'] ): ?>
                <p style="margin:0 0 1rem;font-weight:<?= $bw ?>;color:<?= $pri ?>;font-size:0.75rem;text-transform:uppercase;letter-spacing:0.1em;"><?= esc_html( $s['ty_eyebrow'] ) ?></p>
                <?php endif; ?>

                <h1 style="margin:0 0 1.5rem;font-size:clamp(2rem,5vw,3.25rem);font-weight:<?= $bw ?>;line-height:1.15;color:<?= $tc ?>;">
                    <?= esc_html( $s['ty_heading_line1'] ) ?><?php if ( $s['ty_heading_line2'] ): ?><br/><?= esc_html( $s['ty_heading_line2'] ) ?><?php endif; ?>
                </h1>

                <?php if ( $s['ty_body'] ): ?>
                <p style="margin:0 0 2.5rem;font-size:1.1rem;color:<?= $mc ?>;max-width:32rem;"><?= esc_html( $s['ty_body'] ) ?></p>
                <?php endif; ?>

                <?php if ( $s['ty_social_show'] === '1' && $s['ty_social_url'] ): ?>
                <a href="<?= esc_url( $s['ty_social_url'] ) ?>" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;gap:0.875rem;text-decoration:none;">
                    <span style="display:flex;justify-content:center;align-items:center;background:<?= $pri ?>1a;border-radius:50%;width:48px;height:48px;flex-shrink:0;color:<?= $pri ?>;transition:background 0.2s;" onmouseover="this.style.background='<?= $pri ?>33'" onmouseout="this.style.background='<?= $pri ?>1a'">
                        <?= cfg_icon( $soc_icon, 22 ) ?>
                    </span>
                    <span>
                        <span style="display:block;font-weight:<?= $bw ?>;color:<?= $tc ?>;font-size:0.9rem;"><?= esc_html( $s['ty_social_label'] ) ?></span>
                        <?php if ( $s['ty_social_handle'] ): ?>
                        <span style="font-size:0.8rem;color:<?= $mc ?>;"><?= esc_html( $s['ty_social_handle'] ) ?></span>
                        <?php endif; ?>
                    </span>
                </a>
                <?php endif; ?>
            </div>

            <!-- Right: Image -->
            <?php if ( $s['ty_show_image'] === '1' ): ?>
            <?php if ( ! empty( $s['ty_image_url'] ) ): ?>
            <div class="cfg-ty-img" style="border-radius:24px;overflow:hidden;position:relative;box-shadow:0 8px 40px rgba(0,0,0,0.12);">
                <div style="padding-bottom:75%;position:relative;height:0;overflow:hidden;">
                    <img src="<?= esc_url( $s['ty_image_url'] ) ?>" alt="<?= esc_attr( $s['ty_image_alt'] ) ?>" style="position:absolute;top:0;left:0;width:100%;height:100%;object-fit:cover;display:block;"/>
                </div>
            </div>
            <?php else: ?>
            <div class="cfg-ty-img" style="border-radius:24px;padding-bottom:75%;position:relative;background:#f4f4f5;">
                <span style="position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;color:#aaa;font-size:0.875rem;padding:1rem;text-align:center;">Set an image URL in Settings → Thank You Page</span>
            </div>
            <?php endif; ?>
            <?php endif; ?>

        </div>
    </div>
    <?php
    return ob_get_clean();
}

// ═══════════════════════════════════════════════════════════════
//  AJAX HANDLER
// ═══════════════════════════════════════════════════════════════
// Pages with these forms are often full-page cached (Cloudflare/Sucuri/LiteSpeed) for days,
// which freezes an expired nonce into the HTML. Forms fetch a fresh one from admin-ajax at submit time.
add_action( 'wp_ajax_cfg_fresh_nonce',        'cfg_ajax_fresh_nonce' );
add_action( 'wp_ajax_nopriv_cfg_fresh_nonce', 'cfg_ajax_fresh_nonce' );
function cfg_ajax_fresh_nonce() {
    nocache_headers();
    wp_send_json_success( [
        'cfg_submit'         => wp_create_nonce( 'cfg_submit' ),
        'cfg_aligner_submit' => wp_create_nonce( 'cfg_aligner_submit' ),
        'cfg_implant_submit' => wp_create_nonce( 'cfg_implant_submit' ),
        'cfg_review_submit'  => wp_create_nonce( 'cfg_review_submit' ),
    ] );
}

// Keep CDNs/page caches from storing pages that contain a form, so visitors never get a stale form.
add_action( 'template_redirect', 'cfg_nocache_form_pages', 1 );
function cfg_nocache_form_pages() {
    if ( is_admin() || ! is_singular() ) return;
    $id   = get_queried_object_id();
    $hay  = (string) get_post_field( 'post_content', $id ) . (string) get_post_meta( $id, '_elementor_data', true );
    $tags = [ 'contact_form_ghl', 'contact_form_embed', 'aligner_form_ghl', 'implant_estimator_ghl', 'cfg_review_form', 'review_form_ghl' ];
    foreach ( $tags as $t ) {
        if ( strpos( $hay, '[' . $t ) !== false ) {
            if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
            nocache_headers();
            header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true );
            header( 'CDN-Cache-Control: no-store', true );
            header( 'Cloudflare-CDN-Cache-Control: no-store', true );
            do_action( 'litespeed_control_set_nocache', 'contact-form-ghl form page' );
            return;
        }
    }
}

// Logged-out nonces are the same public value for every visitor, so on these anonymous lead forms
// they only guard against cross-site posts. CDNs can serve days-old pages with expired nonces, so
// when the nonce is stale we fall back to an equivalent same-origin check (honeypot still applies).
function cfg_verify_public_nonce( $value, $action ) {
    if ( is_string( $value ) && $value !== '' && wp_verify_nonce( $value, $action ) ) return true;
    $site = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
    foreach ( [ 'HTTP_ORIGIN', 'HTTP_REFERER' ] as $h ) {
        if ( empty( $_SERVER[ $h ] ) ) continue;
        $host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( wp_unslash( $_SERVER[ $h ] ), PHP_URL_HOST ) ) );
        return $site !== '' && $host === $site;
    }
    return false;
}

function cfg_fresh_nonce_js() {
    return "window.cfgFreshNonce=window.cfgFreshNonce||function(url,key,fallback){return fetch(url,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'action=cfg_fresh_nonce',cache:'no-store',credentials:'same-origin'}).then(function(r){return r.json();}).then(function(d){return (d&&d.success&&d.data&&d.data[key])||fallback;}).catch(function(){return fallback;});};";
}

add_action( 'wp_ajax_cfg_submit',        'cfg_ajax_submit' );
add_action( 'wp_ajax_nopriv_cfg_submit', 'cfg_ajax_submit' );

function cfg_ajax_submit() {
    if ( ! cfg_verify_public_nonce( $_POST['cfg_nonce'] ?? '', 'cfg_submit' ) ) {
        wp_send_json_error( 'Security check failed. Please refresh and try again.' );
    }

    $s = cfg_get();

    // ── Honeypot ─────────────────────────────────────────────
    if ( $s['spam_honeypot'] === '1' ) {
        $hp = sanitize_text_field( $_POST['cfg_hp'] ?? '' );
        if ( ! empty( $hp ) ) {
            wp_send_json_error( 'Submission blocked.' );
        }
    }

    // ── reCAPTCHA v3 ─────────────────────────────────────────
    if ( ! empty( $s['spam_recaptcha_secret'] ) ) {
        $rc_token = sanitize_text_field( $_POST['cfg_rc'] ?? '' );
        if ( empty( $rc_token ) ) {
            wp_send_json_error( 'reCAPTCHA verification missing. Please try again.' );
        }
        $rc_resp = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', [
            'body'    => [ 'secret' => $s['spam_recaptcha_secret'], 'response' => $rc_token ],
            'timeout' => 10,
        ] );
        if ( ! is_wp_error( $rc_resp ) ) {
            $rc_data = json_decode( wp_remote_retrieve_body( $rc_resp ), true );
            if ( empty( $rc_data['success'] ) || ( isset( $rc_data['score'] ) && $rc_data['score'] < 0.5 ) ) {
                wp_send_json_error( 'reCAPTCHA score too low. Please try again.' );
            }
        }
    }

    // ── Sanitise inputs ──────────────────────────────────────
    $first        = sanitize_text_field( $_POST['firstName']    ?? '' );
    $last         = sanitize_text_field( $_POST['lastName']     ?? '' );
    $email        = sanitize_email(      $_POST['email']        ?? '' );
    $phone        = sanitize_text_field( $_POST['phone']        ?? '' );
    $treatment    = sanitize_text_field( $_POST['treatment']    ?? '' );
    $patient_type = sanitize_text_field( $_POST['patient_type'] ?? '' );
    // Whitelist patient_type to prevent arbitrary values from being pushed to GHL
    if ( $patient_type !== '' && ! in_array( $patient_type, [ 'New patient', 'Existing patient' ], true ) ) {
        $patient_type = '';
    }

    // ── Validate ─────────────────────────────────────────────
    if ( $s['req_first_name'] === '1' && empty( $first ) )       wp_send_json_error( 'First name is required.' );
    if ( $s['req_last_name']  === '1' && empty( $last ) )        wp_send_json_error( 'Last name is required.' );
    if ( $s['req_email']      === '1' && ! is_email( $email ) )  wp_send_json_error( 'A valid email address is required.' );
    if ( $s['req_phone']      === '1' && empty( $phone ) )       wp_send_json_error( 'Phone number is required.' );
    if ( $s['req_treatment']  === '1' && $s['show_treatment'] === '1' && empty( $treatment ) )
        wp_send_json_error( 'Please select a treatment type.' );
    if ( $s['req_patient_type'] === '1' && $s['show_patient_type'] === '1' && empty( $patient_type ) )
        wp_send_json_error( 'Please select whether you are a new or existing patient.' );

    if ( empty( $s['ghl_api_key'] ) || empty( $s['ghl_location_id'] ) ) {
        wp_send_json_error( 'The form is not fully configured yet. Please contact us directly.' );
    }

    // ── Build GHL payload ────────────────────────────────────
    $custom_fields = [];
    $custom_fields[] = [ 'key' => 'automation_tester', 'field_value' => 'contact_form_ok' ];
    $custom_fields[] = [ 'key' => 'latest_form_date',  'field_value' => current_time( 'M j, Y g:i A' ) ];
    if ( ! empty( $treatment ) ) {
        $custom_fields[] = [ 'key' => 'treatment_type', 'field_value' => $treatment ];
    }
    if ( ! empty( $patient_type ) ) {
        $custom_fields[] = [ 'key' => 'patient_type', 'field_value' => $patient_type ];
    }
    // UTM / GCLID → GHL. The JS sends lowercase POST keys, but the fields in GHL
    // were auto-provisioned with mixed-case keys (UTMCampaign_custom, GCLID_custom, etc.).
    // GHL matching is supposed to be case-insensitive on fieldKey but some sub-accounts
    // (Riverwalk in particular) don't accept the lowercase form, so we push with the
    // exact case the fields were created with.
    $utm_key_map = [
        // GHL normalizes fieldKey to lowercase on create — even if the field was
        // originally created with mixed case. Push in lowercase to match what's stored.
        'utmcampaign_custom' => 'utmcampaign_custom',
        'utmmedium_custom'   => 'utmmedium_custom',
        'utmcontent_custom'  => 'utmcontent_custom',
        'utmkeyword_custom'  => 'utmkeyword_custom',
        'utmterm_custom'     => 'utmterm_custom',
        'gclid_custom'       => 'gclid_custom',
    ];
    foreach ( $utm_key_map as $post_key => $ghl_key ) {
        $val = sanitize_text_field( $_POST[ $post_key ] ?? '' );
        if ( $val !== '' ) $custom_fields[] = [ 'key' => $ghl_key, 'field_value' => $val ];
    }

    $payload = [
        'firstName'  => $first,
        'lastName'   => $last,
        'email'      => $email,
        'phone'      => $phone,
        'locationId' => $s['ghl_location_id'],
        'source'     => 'Website Contact Form',
        'tags'       => [ 'website-contact-form' ],
    ];
    if ( $custom_fields ) $payload['customFields'] = $custom_fields;

    // ── POST to GHL ──────────────────────────────────────────
    $response = wp_remote_post( 'https://services.leadconnectorhq.com/contacts/upsert', [
        'headers' => [
            'Authorization' => 'Bearer ' . $s['ghl_api_key'],
            'Content-Type'  => 'application/json',
            'Version'       => '2021-07-28',
        ],
        'body'    => wp_json_encode( $payload ),
        'timeout' => 15,
    ] );

    if ( is_wp_error( $response ) ) {
        error_log( '[CFG] GHL request failed: ' . $response->get_error_message() );
        wp_send_json_error( 'Could not reach the CRM. Please try again in a moment.' );
    }

    $code = wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    $ghl_ok = ( $code === 200 || $code === 201 );
    $entry_meta = array_filter( [
        'treatment'    => $treatment,
        'patient_type' => $patient_type,
        'utm_campaign' => sanitize_text_field( $_POST['utmcampaign_custom'] ?? '' ),
        'utm_medium'   => sanitize_text_field( $_POST['utmmedium_custom']   ?? '' ),
        'utm_content'  => sanitize_text_field( $_POST['utmcontent_custom']  ?? '' ),
        'utm_keyword'  => sanitize_text_field( $_POST['utmkeyword_custom']  ?? '' ),
        'utm_term'     => sanitize_text_field( $_POST['utmterm_custom']     ?? '' ),
        'gclid'        => sanitize_text_field( $_POST['gclid_custom']       ?? '' ),
    ] );
    $cfg_landing_url = cfg_lead_landing_url();
    if ( $cfg_landing_url !== '' ) $entry_meta['landing'] = $cfg_landing_url;
    $entry_meta = array_merge( $entry_meta, cfg_lead_src() ); // this visit's traffic source wins
    $entry_meta['_ghl_fields_sent'] = $custom_fields;
    $entry_meta['_ghl_http_code']   = $code;
    $entry_meta['_ghl_response']    = $body;
    error_log( '[CFG Contact] sent customFields: ' . wp_json_encode( $custom_fields ) );
    error_log( '[CFG Contact] GHL HTTP ' . $code . ': ' . wp_json_encode( $body ) );
    cfg_log_entry( 'contact', $first, $last, $email, $phone, $entry_meta, $ghl_ok ? 'ok' : 'error' );

    if ( $ghl_ok ) {
        wp_send_json_success( 'Contact created.' );
    } else {
        $msg = $body['message'] ?? ( 'Unexpected error (HTTP ' . $code . ').' );
        wp_send_json_error( $msg );
    }
}

// ═══════════════════════════════════════════════════════════════
//  ALIGNER QUIZ — DEFAULTS & OPTION
// ═══════════════════════════════════════════════════════════════
define( 'CFG_ALG_OPTION', 'cfg_aligner_steps' );

function cfg_aligner_defaults() {
    return [
        [
            'type'     => 'intro',
            'title'    => 'Your Treatment Estimate & Discount',
            'subtitle' => "Just a few questions and we'll provide you with an instant estimate for your clear aligner treatment, and you'll also receive:",
            'bullets'  => "An estimate of treatment cost and duration, plus a \$1000 discount\nAlternative affordable options to improve your smile\nA 3D scan assessment to visualize your future results",
            'btn_text' => 'Start Questions',
        ],
        [
            'type'      => 'yesno',
            'question'  => 'Have you had orthodontic treatment before?',
            'hint'      => '',
            'field_key' => 'prev_orthodontic',
        ],
        [
            'type'      => 'yesno',
            'question'  => 'Do you currently have any dental crowns, bridges, implants, or veneers?',
            'hint'      => '(Existing dental work might affect the treatment plan.)',
            'field_key' => 'dental_work',
        ],
        [
            'type'      => 'image',
            'question'  => 'How would you describe your teeth alignment?',
            'hint'      => '(This will help in assessing the complexity of the alignment issue.)',
            'field_key' => 'teeth_alignment',
            'choices'   => [
                [ 'label' => 'Very crowded',       'emoji' => '😬', 'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Crowding-Teeth-300x300-1.webp' ],
                [ 'label' => 'Moderately crowded', 'emoji' => '😐', 'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Crowding-Teeth-300x300-1.webp' ],
                [ 'label' => 'Slightly crowded',   'emoji' => '🙂', 'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Crowding-Teeth-300x300-1.webp' ],
                [ 'label' => 'Gaps between teeth', 'emoji' => '😁', 'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Teeth-Gap-1-300x300-1.webp' ],
                [ 'label' => 'Generally straight', 'emoji' => '😊', 'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Preserving-Natural-Teeth.png' ],
            ],
        ],
        [
            'type'      => 'image',
            'question'  => 'Do you experience any of the following issues?',
            'hint'      => '(Specific bite issues might require specialized treatment approaches.)',
            'field_key' => 'bite_issues',
            'choices'   => [
                [ 'label' => 'Overbite',          'emoji' => '🔼', 'img' => plugin_dir_url( __FILE__ ) . 'assets/images/admin-ajax.webp' ],
                [ 'label' => 'Underbite',         'emoji' => '🔽', 'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Underbite-1-300x300-1.webp' ],
                [ 'label' => 'Crossbite',         'emoji' => '↔️',  'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Crossbite-1-300x300-1.webp' ],
                [ 'label' => 'Open bite',         'emoji' => '⭕',  'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Open-bite-Teeth-1-300x300-1.webp' ],
                [ 'label' => 'None of the above', 'emoji' => '✅',  'img' => plugin_dir_url( __FILE__ ) . 'assets/images/Aesthetic-improvement-1-300x300-1.webp' ],
            ],
        ],
        [
            'type'      => 'yesno',
            'question'  => 'Do you have dental insurance that covers orthodontic treatments?',
            'hint'      => '',
            'field_key' => 'has_insurance',
        ],
        [
            'type'     => 'content',
            'title'    => 'Limited Time Offer',
            'subtitle' => 'Get an average of $3000 in savings',
            'bullets'  => "Extra \$1000 Off with this online estimate\nFree consultation (valued at \$500)\nFree Retainers (worth up to \$1500)",
            'btn_text' => 'Continue to Get My Estimate',
        ],
        [
            'type'     => 'contact',
            'title'    => 'Get Your Estimate & $1000 Discount',
            'subtitle' => 'We will text you your estimate & discount offer. We can also call if you prefer.',
            'btn_text' => 'Text Me My Estimate',
        ],
    ];
}

/**
 * Enforce the standard aligner question order required by the company template.
 * Preserves customizations of standard steps. Extra (non-standard) custom questions
 * are kept and placed between has_insurance and the Limited Time Offer step.
 */
function cfg_aligner_enforce_standard_order( $steps ) {
    if ( ! is_array( $steps ) || empty( $steps ) ) return cfg_aligner_defaults();

    $canonical = [ '_intro', 'prev_orthodontic', 'dental_work', 'teeth_alignment', 'bite_issues', 'has_insurance', '_content', '_contact' ];
    $defaults  = cfg_aligner_defaults();

    $key_of = function( $step ) {
        $t = $step['type'] ?? '';
        if ( $t === 'intro' )   return '_intro';
        if ( $t === 'content' ) return '_content';
        if ( $t === 'contact' ) return '_contact';
        return $step['field_key'] ?? '';
    };

    $defaults_by_key = [];
    foreach ( $defaults as $d ) {
        $k = $key_of( $d );
        if ( $k !== '' ) $defaults_by_key[ $k ] = $d;
    }

    $saved_by_key = [];
    $extras       = [];
    foreach ( $steps as $s ) {
        $k = $key_of( $s );
        if ( in_array( $k, $canonical, true ) && ! isset( $saved_by_key[ $k ] ) ) {
            $saved_by_key[ $k ] = $s;
        } else {
            $extras[] = $s;
        }
    }

    $out = [];
    foreach ( $canonical as $k ) {
        if ( $k === '_content' && ! empty( $extras ) ) {
            foreach ( $extras as $e ) $out[] = $e;
            $extras = [];
        }
        if ( isset( $saved_by_key[ $k ] ) )       $out[] = $saved_by_key[ $k ];
        elseif ( isset( $defaults_by_key[ $k ] ) ) $out[] = $defaults_by_key[ $k ];
    }
    foreach ( $extras as $e ) $out[] = $e;

    return array_values( $out );
}

function cfg_aligner_get() {
    $saved = get_option( CFG_ALG_OPTION );
    $steps = ( ! empty( $saved ) && is_array( $saved ) ) ? $saved : cfg_aligner_defaults();
    // Runtime-inject image URLs for any saved steps that still have empty img fields.
    $img_map = [
        'Very crowded'       => 'Crowding-Teeth-300x300-1.webp',
        'Moderately crowded' => 'Crowding-Teeth-300x300-1.webp',
        'Slightly crowded'   => 'Crowding-Teeth-300x300-1.webp',
        'Gaps between teeth' => 'Teeth-Gap-1-300x300-1.webp',
        'Generally straight' => 'Preserving-Natural-Teeth.png',
        'Overbite'           => 'admin-ajax.webp',
        'Underbite'          => 'Underbite-1-300x300-1.webp',
        'Crossbite'          => 'Crossbite-1-300x300-1.webp',
        'Open bite'          => 'Open-bite-Teeth-1-300x300-1.webp',
        'None of the above'  => 'Aesthetic-improvement-1-300x300-1.webp',
    ];
    $base = plugin_dir_url( __FILE__ ) . 'assets/images/';
    foreach ( $steps as &$step ) {
        if ( ( $step['type'] ?? '' ) !== 'image' || empty( $step['choices'] ) ) continue;
        foreach ( $step['choices'] as &$choice ) {
            if ( ! empty( $choice['img'] ) ) continue;
            $file = $img_map[ $choice['label'] ?? '' ] ?? '';
            if ( $file !== '' ) $choice['img'] = $base . $file;
        }
        unset( $choice );
    }
    unset( $step );
    return $steps;
}

add_action( 'admin_init', function () {
    register_setting( CFG_SLUG, CFG_ALG_OPTION, [ 'sanitize_callback' => 'cfg_aligner_sanitize' ] );

    // One-time migration: fix bullets corrupted by double wp_unslash (literal n instead of newlines).
    // Pattern: a word char / closing paren followed by 'n' then an uppercase letter = corrupted \n.
    $data = get_option( CFG_ALG_OPTION );
    if ( is_array( $data ) ) {
        $changed = false;
        foreach ( $data as &$step ) {
            if ( ! empty( $step['bullets'] ) && strpos( $step['bullets'], "\n" ) === false ) {
                $fixed = preg_replace( '/([a-z0-9$)])n([A-Z])/', "$1\n$2", $step['bullets'] );
                if ( $fixed !== $step['bullets'] ) {
                    $step['bullets'] = $fixed;
                    $changed = true;
                }
            }
        }
        unset( $step );
        if ( $changed ) update_option( CFG_ALG_OPTION, $data );
    }

    // One-time migration: enforce the standard aligner question order across all sites.
    // Preserves any customizations of standard steps and keeps extras between the last
    // standard question and the Limited Time Offer step.
    if ( get_option( 'cfg_alg_std_order_v1', '0' ) !== '1' ) {
        $saved = get_option( CFG_ALG_OPTION );
        if ( is_array( $saved ) && ! empty( $saved ) ) {
            $reordered = cfg_aligner_enforce_standard_order( $saved );
            update_option( CFG_ALG_OPTION, $reordered );
        }
        update_option( 'cfg_alg_std_order_v1', '1' );
    }

    // One-time migration: fix mismatched images on the teeth_alignment step.
    // Admin media picks have landed where "Very/Moderately/Slightly crowded" choices
    // point at bite-issue images (open bite, crossbite, admin-ajax=overbite), which
    // confuses visitors who then see those same images on the next (bite) question.
    // Any crowded choice whose image URL doesn't name a crowding asset gets reset.
    if ( get_option( 'cfg_alg_fix_crowded_imgs_v1', '0' ) !== '1' ) {
        $saved = get_option( CFG_ALG_OPTION );
        if ( is_array( $saved ) ) {
            $crowding_url = plugin_dir_url( __FILE__ ) . 'assets/images/Crowding-Teeth-300x300-1.webp';
            $crowded_labels = [ 'Very crowded', 'Moderately crowded', 'Slightly crowded' ];
            $changed = false;
            foreach ( $saved as &$step ) {
                if ( ( $step['field_key'] ?? '' ) !== 'teeth_alignment' ) continue;
                if ( empty( $step['choices'] ) || ! is_array( $step['choices'] ) ) continue;
                foreach ( $step['choices'] as &$choice ) {
                    $label = $choice['label'] ?? '';
                    if ( ! in_array( $label, $crowded_labels, true ) ) continue;
                    $img = $choice['img'] ?? '';
                    if ( $img && stripos( $img, 'Crowding' ) !== false ) continue;
                    $choice['img'] = $crowding_url;
                    $changed = true;
                }
                unset( $choice );
            }
            unset( $step );
            if ( $changed ) update_option( CFG_ALG_OPTION, $saved );
        }
        update_option( 'cfg_alg_fix_crowded_imgs_v1', '1' );
    }
} );

add_action( 'wp_ajax_cfg_aligner_restore_order', function () {
    check_ajax_referer( 'cfg_fields_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
    $saved = get_option( CFG_ALG_OPTION );
    if ( ! is_array( $saved ) || empty( $saved ) ) $saved = cfg_aligner_defaults();
    $reordered = cfg_aligner_enforce_standard_order( $saved );
    update_option( CFG_ALG_OPTION, $reordered );
    wp_send_json_success( 'Restored standard order (' . count( $reordered ) . ' steps).' );
} );

function cfg_aligner_sanitize( $input ) {
    if ( is_string( $input ) && ! empty( $input ) ) {
        // WordPress already calls wp_unslash() on POST values before the sanitize callback.
        // Calling wp_unslash() again strips the backslash from JSON escape sequences like \n,
        // corrupting newlines into literal 'n' characters. Use json_decode directly.
        $decoded = json_decode( $input, true );
        if ( is_array( $decoded ) ) return $decoded;
    }
    return cfg_aligner_defaults();
}

// ═══════════════════════════════════════════════════════════════
//  ALIGNER QUIZ — SHORTCODE [aligner_form_ghl]
// ═══════════════════════════════════════════════════════════════
add_shortcode( 'aligner_form_ghl', 'cfg_aligner_shortcode' );

// Mix a hex colour toward another ($t = 0 keeps $hex, 1 gives $to). Used by the v2 ending palette.
function cfg_hex_mix( $hex, $to, $t ) {
    $a = sscanf( ltrim( $hex, '#' ), '%02x%02x%02x' );
    $b = sscanf( ltrim( $to,  '#' ), '%02x%02x%02x' );
    if ( count( array_filter( $a, 'is_int' ) ) < 3 || count( array_filter( $b, 'is_int' ) ) < 3 ) return $hex;
    $o = '#';
    for ( $i = 0; $i < 3; $i++ ) $o .= sprintf( '%02x', (int) round( $a[ $i ] + ( $b[ $i ] - $a[ $i ] ) * $t ) );
    return $o;
}

function cfg_aligner_shortcode( $atts = [] ) {
    $s      = cfg_get();
    $steps  = cfg_aligner_get();

    // ── Opt-in v2 ending (results preview → first name → phone → confirmation) ──
    // [aligner_form_ghl ending="v2"] is a PREVIEW: it saves nothing, sends nothing to GHL and
    // records no analytics events. Live pages without the attribute are unchanged.
    $atts = shortcode_atts( [ 'ending' => '' ], (array) $atts, 'aligner_form_ghl' );
    $v2 = ( $atts['ending'] === 'v2' );
    if ( $v2 ) {
        // Copy comes from what the quiz already has: the offer step's bullets and the contact step's texts.
        $v2_offer = []; $v2_contact = [];
        foreach ( $steps as $st ) {
            if ( ( $st['type'] ?? '' ) === 'content' && ! $v2_offer )   $v2_offer   = $st;
            if ( ( $st['type'] ?? '' ) === 'contact' && ! $v2_contact ) $v2_contact = $st;
        }
        $v2_bullets = array_filter( array_map( 'trim', explode( "\n", $v2_offer['bullets'] ?? '' ) ) );
        $steps = array_values( array_filter( $steps, function ( $st ) {
            return ! in_array( $st['type'] ?? '', [ 'content', 'contact' ], true );
        } ) );
        foreach ( [ 'v2_results', 'v2_name', 'v2_phone', 'v2_done' ] as $vt ) $steps[] = [ 'type' => $vt ];
        $v2_clinic = get_bloginfo( 'name' );
        $v2_phone  = trim( $s['phone_number'] ?? '' );
        $v2_split  = function ( $line ) { return array_map( 'trim', explode( '|', $line ) ); };
        $v2_lines  = function ( $txt ) { return array_values( array_filter( array_map( 'trim', explode( "\n", (string) $txt ) ) ) ); };
        // Case type / treatment time per alignment answer (Aligner settings → New Lead Capture Ending)
        $v2_cases_js = [];
        foreach ( $v2_lines( $s['alg_v2_case_map'] ?? '' ) as $ln ) {
            $p = $v2_split( $ln );
            if ( count( $p ) >= 3 && $p[0] !== '' ) $v2_cases_js[ strtolower( $p[0] ) ] = [ $p[1], $p[2] ];
        }
        $v2_bite = $v2_split( $s['alg_v2_bite_case'] ?? '' );
        $v2_bite_js = ( count( $v2_bite ) >= 2 && $v2_bite[0] !== '' ) ? [ $v2_bite[0], $v2_bite[1] ] : null;
        $v2_incl = $v2_lines( $s['alg_v2_included'] ?? '' );
        if ( $v2_incl ) $v2_bullets = $v2_incl;
        $v2_note    = trim( $s['alg_v2_phone_note'] ?? '' );
        $v2_docs    = trim( $s['alg_v2_doctors'] ?? '' );
        $v2_addr    = trim( $s['alg_v2_address'] ?? '' );
        $v2_trust   = trim( $s['alg_v2_trust'] ?? '' );
        $v2_sms     = trim( $s['alg_v2_sms_number'] ?? '' );
        $v2_gallery = trim( $s['alg_v2_gallery_url'] ?? '' );
        $v2_ba = [];
        foreach ( $v2_lines( $s['alg_v2_cases'] ?? '' ) as $ln ) {
            $p = $v2_split( $ln );
            if ( count( $p ) >= 2 && $p[0] !== '' && $p[1] !== '' ) $v2_ba[] = [ $p[0], $p[1], $p[2] ?? '' ];
        }
        $v2_ba = array_slice( $v2_ba, 0, 2 );
        $v2_inits  = [];
        $v2_photos = $v2_lines( $s['alg_v2_doctor_photos'] ?? '' );
        $v2_doc_card = function ( $extra, $order ) use ( &$v2_docs, &$v2_addr, &$v2_trust, &$v2_inits, &$v2_photos, &$uid ) {
            if ( $v2_docs === '' && $v2_addr === '' && $v2_trust === '' ) return '';
            $h = '<div class="' . $uid . '-v2doc ' . esc_attr( $extra ) . '" style="order:' . (int) $order . '">';
            if ( $v2_docs !== '' ) {
                $h .= '<div class="top"><div class="' . $uid . '-v2av">';
                foreach ( array_slice( $v2_inits, 0, 3 ) as $ix => $in ) {
                    $ph = $v2_photos[ $ix ] ?? '';
                    $h .= $ph !== ''
                        ? '<em class="ph"><img src="' . esc_url( $ph ) . '" alt="' . esc_attr( $in ) . '" loading="lazy"/></em>'
                        : '<em>' . esc_html( $in ) . '</em>';
                }
                $h .= '</div><div><b>' . esc_html( $v2_docs ) . '</b><small>will review your answers</small></div></div>';
            }
            if ( $v2_addr !== '' )  $h .= '<p><i class="fa-solid fa-location-dot"></i> ' . esc_html( $v2_addr ) . '</p>';
            if ( $v2_trust !== '' ) $h .= '<p><i class="fa-solid fa-check"></i> ' . esc_html( $v2_trust ) . '</p>';
            return $h . '</div>';
        };
        foreach ( preg_split( '/\s*(?:&|,|\band\b)\s*/', $v2_docs ) as $dn ) {
            $w = array_values( array_filter( preg_split( '/\s+/', preg_replace( '/^Dr\.?\s*/i', '', trim( $dn ) ) ) ) );
            if ( $w ) $v2_inits[] = strtoupper( mb_substr( $w[0], 0, 1 ) . ( count( $w ) > 1 ? mb_substr( end( $w ), 0, 1 ) : '' ) );
        }
    }
    $font   = cfg_font_setup( $s );
    $accent = sanitize_hex_color( $s['alg_accent_color'] ?? '#C9A84C' ) ?: '#C9A84C';
    $bg     = sanitize_hex_color( $s['alg_bg_color'] ?? '#ffffff' ) ?: '#ffffff';
    $tc     = sanitize_hex_color( $s['text_color'] ) ?: '#111827';
    $ir     = absint( $s['input_radius'] ) . 'px';
    $br     = absint( $s['btn_radius']   ) . 'px';
    $uid    = 'alg' . wp_rand( 1000, 9999 );
    $nonce  = wp_create_nonce( 'cfg_aligner_submit' );
    $ajax   = admin_url( 'admin-ajax.php' );
    $surl   = esc_js( $s['alg_success_url'] ?? '' );
    $total  = count( $steps );
    $honeypot = $s['spam_honeypot'] === '1';

    // Find submit button text from contact step
    $submit_txt = 'Submit';
    foreach ( $steps as $st ) {
        if ( $st['type'] === 'contact' ) { $submit_txt = esc_js( $st['btn_text'] ?? 'Submit' ); break; }
    }

    if ( ! empty( $font['url'] ) ) {
        echo '<link rel="stylesheet" href="' . esc_url( $font['url'] ) . '">';
    }
    if ( $v2 ) {
        echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Nunito:wght@700;800&display=swap">';
    }

    $alg_tp = floatval( $s['alg_page_top_padding']    ?? 3 ) . 'rem';
    $alg_bp = floatval( $s['alg_page_bottom_padding'] ?? 3 ) . 'rem';

    ob_start(); ?>
<style>
html,body{overflow-x:hidden!important;max-width:100%!important;}
#<?= $uid ?>-wrap{font-family:<?= esc_attr($font['stack']) ?>;color:<?= $tc ?>;box-sizing:border-box;background:<?= $bg ?>;min-height:100vh;width:100%;max-width:100%;overflow-x:hidden;}
#<?= $uid ?>-wrap *,#<?= $uid ?>-wrap *::before,#<?= $uid ?>-wrap *::after{box-sizing:border-box;}
/* Top bar */
#<?= $uid ?>-topbar{width:100%;padding:0.85rem 0;border-bottom:1px solid <?= esc_attr($s['border_color']) ?>;}
#<?= $uid ?>-topbar-inner{max-width:960px;margin:0 auto;padding:0 2rem;display:flex;align-items:center;gap:1.25rem;}
#<?= $uid ?>-counter{font-size:0.7rem;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:<?= esc_attr($s['muted_color']) ?>;white-space:nowrap;flex-shrink:0;}
#<?= $uid ?>-prog-wrap{flex:1;height:3px;background:rgba(0,0,0,0.08);border-radius:9999px;overflow:hidden;}
#<?= $uid ?>-prog-bar{height:100%;background:<?= $accent ?>;border-radius:9999px;transition:width 0.4s ease;width:0%;}
#<?= $uid ?>-trust{font-size:0.7rem;color:<?= esc_attr($s['muted_color']) ?>;white-space:nowrap;flex-shrink:0;}
/* Grid */
#<?= $uid ?>-grid{max-width:960px;margin:0 auto;padding:<?= $alg_tp ?> 2rem <?= $alg_bp ?>;display:grid;grid-template-columns:minmax(0,1fr) 270px;gap:2.5rem;align-items:start;}
/* The anonymous first-child div that wraps the slider must not overflow */
#<?= $uid ?>-grid > div:first-child{min-width:0;width:100%;max-width:100%;overflow:hidden;}
/* ── Slider — IDs/classes used by JS must not change ── */
#<?= $uid ?>-outer{width:100%;overflow:hidden;position:relative;transition:height 0.38s ease;}
#<?= $uid ?>-slider{display:flex;width:100%;min-width:0;transition:transform 0.42s cubic-bezier(0.4,0,0.2,1);will-change:transform;}
/* Each step = exactly the outer width. flex-basis 100% resolves against the slider's explicit width. */
.<?= $uid ?>-step{flex:0 0 100%;width:100%;min-width:0;max-width:100%;box-sizing:border-box;padding:0.5rem 0 2rem;overflow:hidden;overflow-wrap:break-word;word-break:break-word;}
/* Back row */
.<?= $uid ?>-backrow{padding:0.25rem 0 1.25rem;}
/* Ghost "Go back" — heavy !important shield against Elementor/theme button resets */
.<?= $uid ?>-ghost{background:none!important;background-color:transparent!important;border:none!important;border-radius:0!important;box-shadow:none!important;color:<?= esc_attr($s['muted_color']) ?>!important;font-size:0.875rem!important;font-weight:500!important;cursor:pointer!important;font-family:inherit!important;display:inline-flex!important;align-items:center!important;gap:0.45rem!important;padding:0!important;margin:0!important;width:auto!important;height:auto!important;min-height:0!important;min-width:0!important;line-height:1.4!important;text-decoration:none!important;text-transform:none!important;letter-spacing:normal!important;transition:color 0.15s!important;}
.<?= $uid ?>-ghost:hover{color:<?= $tc ?>!important;}
/* Answer cards */
.<?= $uid ?>-card{cursor:pointer;border:1px solid <?= esc_attr($s['border_color']) ?>;border-radius:<?= $br ?>;padding:1.05rem 1.25rem;font-size:0.95rem;font-weight:500;color:<?= $tc ?>;background:<?= $bg ?>;transition:border-color 0.17s,background 0.17s;user-select:none;display:flex;align-items:center;text-align:left;width:100%;box-sizing:border-box;}
.<?= $uid ?>-card:hover{border-color:<?= $tc ?>;background:rgba(0,0,0,0.02);}
.<?= $uid ?>-card.alg-sel{border-color:<?= $tc ?>;border-width:2px;background:rgba(0,0,0,0.025);font-weight:600;}
/* Choices list */
.<?= $uid ?>-choices{display:flex;flex-direction:column;gap:0.5rem;margin-bottom:1.75rem;}
/* Image grids */
.<?= $uid ?>-img3{display:grid;grid-template-columns:repeat(3,1fr);gap:0.625rem;margin-bottom:1.75rem;}
.<?= $uid ?>-img2{display:grid;grid-template-columns:1fr 1fr;gap:0.625rem;margin-bottom:1.75rem;}
.<?= $uid ?>-img2 .<?= $uid ?>-card,.<?= $uid ?>-img3 .<?= $uid ?>-card{flex-direction:column;justify-content:center;align-items:center;text-align:center;min-height:100px;padding:1rem 0.75rem;gap:0.5rem;}
.<?= $uid ?>-img2 .<?= $uid ?>-card:hover,.<?= $uid ?>-img3 .<?= $uid ?>-card:hover,.<?= $uid ?>-img2 .<?= $uid ?>-card.alg-sel,.<?= $uid ?>-img3 .<?= $uid ?>-card.alg-sel{transform:translateY(-2px);}
/* CTA button — full !important shield against Elementor */
.<?= $uid ?>-btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:0.5rem!important;background:<?= $accent ?>!important;color:#fff!important;border:none!important;border-radius:<?= $br ?>!important;font-weight:600!important;cursor:pointer!important;font-family:inherit!important;transition:filter 0.18s,transform 0.12s!important;letter-spacing:0.01em!important;padding:0.75rem 1.5rem!important;font-size:0.9rem!important;box-sizing:border-box!important;text-decoration:none!important;text-transform:none!important;box-shadow:none!important;outline:none!important;}
.<?= $uid ?>-btn:hover{<?= $s['btn_hover_bg_color'] ? 'background:'.esc_attr($s['btn_hover_bg_color']).'!important;'.($s['btn_hover_text_color']?'color:'.esc_attr($s['btn_hover_text_color']).'!important;':''):'filter:brightness(1.08)!important;'?>}
.<?= $uid ?>-btn:active{transform:scale(0.97)!important;}
/* Nav row */
.<?= $uid ?>-navrow{display:flex;justify-content:flex-end;margin-top:1.25rem;}
/* Inputs */
.<?= $uid ?>-input{width:100%!important;padding:0.75rem 1rem!important;border:1px solid <?= esc_attr($s['border_color']) ?>!important;border-radius:<?= $ir ?>!important;font-size:0.9rem!important;outline:none!important;font-family:inherit!important;color:<?= $tc ?>!important;background:<?= $bg ?>!important;transition:border-color 0.2s,box-shadow 0.2s!important;box-sizing:border-box!important;}
.<?= $uid ?>-input:focus{border-color:<?= $accent ?>!important;box-shadow:0 0 0 3px <?= $accent ?>22!important;}
/* Field error state — red border, optional message below */
.cfg-field-error .<?= $uid ?>-input,.cfg-field-error input,.cfg-field-error .iti{border-color:#dc2626!important;box-shadow:0 0 0 3px rgba(220,38,38,.12)!important;}
.cfg-field-error .iti input[type=tel]{border-color:#dc2626!important;}
.cfg-field-msg{display:block;margin-top:.35rem;font-size:.72rem;color:#dc2626;font-weight:600;line-height:1.4;}
@keyframes cfgShake{0%,100%{transform:translateX(0);}25%{transform:translateX(-6px);}50%{transform:translateX(6px);}75%{transform:translateX(-3px);}}
.cfg-shake{animation:cfgShake .35s ease;}
.<?= $uid ?>-fgrid{display:grid;grid-template-columns:1fr 1fr;gap:0.875rem;}
/* Sidebar */
#<?= $uid ?>-sidebar{position:sticky;top:2rem;}
.<?= $uid ?>-scard{border:1px solid <?= esc_attr($s['border_color']) ?>;border-radius:<?= absint($s['card_radius']) ?>px;overflow:hidden;background:<?= $bg ?>;}
.<?= $uid ?>-scard-hd{padding:0.8rem 1.1rem;border-bottom:1px solid <?= esc_attr($s['border_color']) ?>;display:flex;align-items:center;gap:0.5rem;}
.<?= $uid ?>-scard-hd span{font-size:0.7rem;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:<?= esc_attr($s['muted_color']) ?>;}
.<?= $uid ?>-scard-hd i{font-size:0.8rem;color:<?= esc_attr($s['muted_color']) ?>;}
.<?= $uid ?>-scard-bd{padding:0.1rem 1.1rem 0.35rem;}
.<?= $uid ?>-chip{display:flex;align-items:baseline;gap:0.4rem;padding:0.55rem 0;border-bottom:1px solid <?= esc_attr($s['border_color']) ?>;font-size:0.82rem;line-height:1.4;}
.<?= $uid ?>-chip:last-child{border-bottom:none;}
.<?= $uid ?>-chip-k{color:<?= esc_attr($s['muted_color']) ?>;flex-shrink:0;font-size:0.75rem;}
.<?= $uid ?>-chip-v{color:<?= $tc ?>;font-weight:600;}
/* ── RESPONSIVE ── */
@media(max-width:860px){
  #<?= $uid ?>-topbar-inner{padding:0 1.5rem;}
  #<?= $uid ?>-grid{grid-template-columns:1fr!important;gap:1rem;padding-left:1.5rem;padding-right:1.5rem;}
  #<?= $uid ?>-sidebar{position:static;}
}
@media(max-width:560px){
  #<?= $uid ?>-topbar-inner{padding:0 1rem;}
  #<?= $uid ?>-trust{display:none;}
  #<?= $uid ?>-grid{padding:1.25rem 1rem 3rem;}
  .<?= $uid ?>-card{font-size:0.9rem;padding:0.9rem 1rem;}
  .<?= $uid ?>-card i{font-size:1.1rem;}
  .<?= $uid ?>-fgrid{grid-template-columns:1fr!important;}
  .<?= $uid ?>-input{font-size:16px!important;}
  .<?= $uid ?>-btn{width:100%!important;padding:0.85rem 1rem!important;font-size:0.9rem!important;}
  .<?= $uid ?>-navrow{justify-content:stretch!important;}
  .<?= $uid ?>-navrow .<?= $uid ?>-btn{width:100%!important;}
  .<?= $uid ?>-img3,.<?= $uid ?>-img2{grid-template-columns:1fr!important;}
  .<?= $uid ?>-img2 .<?= $uid ?>-card,.<?= $uid ?>-img3 .<?= $uid ?>-card{flex-direction:row!important;justify-content:flex-start!important;text-align:left!important;min-height:unset!important;padding:0.85rem 1rem!important;gap:0.75rem!important;}
  .<?= $uid ?>-img2 .<?= $uid ?>-card img,.<?= $uid ?>-img3 .<?= $uid ?>-card img{width:52px!important;height:52px!important;}
}
@keyframes <?= $uid ?>_shake{0%,100%{transform:translateX(0)}20%{transform:translateX(-7px)}40%{transform:translateX(7px)}60%{transform:translateX(-4px)}80%{transform:translateX(4px)}}
<?php if ( $v2 ):
    $v2btn  = cfg_hex_mix( $accent, '#000000', 0.25 );
    $v2dark = cfg_hex_mix( $accent, '#000000', 0.6 );
    $v2tint = cfg_hex_mix( $accent, '#ffffff', 0.9 );
    $mc     = esc_attr( $s['muted_color'] );
    $bc     = esc_attr( $s['border_color'] ); ?>
/* ── v2 ending (preview) ── */
/* Full-bleed: break out of the theme's boxed content area */
#<?= $uid ?>-wrap.<?= $uid ?>-v2mode{width:100vw!important;max-width:100vw!important;margin-left:calc(50% - 50vw)!important;margin-right:calc(50% - 50vw)!important;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-topbar{border-bottom:none;padding:1rem 0 0;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-topbar-inner{flex-wrap:wrap;gap:0.7rem 1rem;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-counter{order:2;margin-left:auto;text-transform:none;letter-spacing:0;font-size:0.8rem;font-weight:600;color:<?= $mc ?>;font-family:Montserrat,sans-serif;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-prog-wrap{order:3;flex:0 0 100%;height:4px;background:#e5e7eb;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-prog-bar{background:<?= $v2btn ?>;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-trust{display:none;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2end #<?= $uid ?>-topbar-inner{max-width:480px;padding:0 1.25rem;transition:max-width .3s ease;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2end #<?= $uid ?>-sidebar{display:none;}
#<?= $uid ?>-wrap.<?= $uid ?>-v2end #<?= $uid ?>-grid{grid-template-columns:minmax(0,1fr)!important;max-width:480px;padding:1.5rem 1.25rem 3rem;}
.<?= $uid ?>-v2{font-family:Montserrat,sans-serif;color:#374151;display:flex;flex-direction:column;}
/* Phone (canvas layout): one column, items in the canvas order */
.<?= $uid ?>-v2main,.<?= $uid ?>-v2side{display:contents;}
.<?= $uid ?>-v2desk{display:none!important;}
@media(min-width:600px){
  #<?= $uid ?>-wrap.<?= $uid ?>-v2end #<?= $uid ?>-grid{max-width:560px;}
  #<?= $uid ?>-wrap.<?= $uid ?>-v2end #<?= $uid ?>-topbar-inner{max-width:560px;}
}
/* Desktop: form on the left, offer / trust / results on the right */
@media(min-width:900px){
  #<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-grid{max-width:1240px;padding-left:3rem;padding-right:3rem;grid-template-columns:minmax(0,1fr) 340px;column-gap:4.5rem;}
  #<?= $uid ?>-wrap.<?= $uid ?>-v2mode #<?= $uid ?>-topbar-inner{max-width:1240px;padding:0 3rem;}
  #<?= $uid ?>-wrap.<?= $uid ?>-v2end #<?= $uid ?>-grid{max-width:1240px;padding:3rem 3rem 4rem;}
  #<?= $uid ?>-wrap.<?= $uid ?>-v2end #<?= $uid ?>-topbar-inner{max-width:1240px;padding:0 3rem;}
  .<?= $uid ?>-v2{display:grid;grid-template-columns:minmax(0,1fr) 420px;column-gap:4.5rem;align-items:start;}
  .<?= $uid ?>-v2main,.<?= $uid ?>-v2side{display:flex;flex-direction:column;}
  .<?= $uid ?>-v2side{padding-top:0.25rem;}
  .<?= $uid ?>-v2side > :first-child{margin-top:0!important;}
  .<?= $uid ?>-v2desk{display:block!important;}
  .<?= $uid ?>-v2 h2{font-size:34px!important;margin-bottom:0.75rem!important;}
  .<?= $uid ?>-v2sub{font-size:1rem!important;}
  .<?= $uid ?>-v2main .<?= $uid ?>-v2stat b{font-size:1.5rem;}
  .<?= $uid ?>-v2main .<?= $uid ?>-v2fine{text-align:left;}
  .<?= $uid ?>-v2main .<?= $uid ?>-v2link{margin-left:0;}
  .<?= $uid ?>-v2main .<?= $uid ?>-v2call{text-align:left;}
  .<?= $uid ?>-v2side h3{margin-top:0!important;}
  .<?= $uid ?>-v2ba .pics,.<?= $uid ?>-v2ba .pics div,.<?= $uid ?>-v2ba .pics div img{height:150px!important;}
}
.<?= $uid ?>-v2 .<?= $uid ?>-ghost{font-family:Montserrat,sans-serif!important;font-size:0.8rem!important;}
.<?= $uid ?>-v2ba .pics{overflow:hidden;}
.<?= $uid ?>-v2ba .pics div{overflow:hidden;height:140px;}
.<?= $uid ?>-v2ba .pics div img{width:100%!important;height:140px!important;max-width:none!important;object-fit:cover;display:block;margin:0!important;}
.<?= $uid ?>-v2 p{font-weight:400;}
.<?= $uid ?>-v2 a.<?= $uid ?>-btn,.<?= $uid ?>-v2 a.<?= $uid ?>-btn:hover,.<?= $uid ?>-v2 a.<?= $uid ?>-btn:visited{color:#fff!important;}
.<?= $uid ?>-v2 a.<?= $uid ?>-v2call{font-size:0.9rem!important;font-family:Montserrat,sans-serif!important;line-height:1.4!important;}
#<?= $uid ?>-v2banner{background:#fff7ed;color:#9a3412;font-size:12px;font-weight:600;text-align:center;padding:6px 12px;border-bottom:1px solid #fed7aa;}
#<?= $uid ?>-brand{font-family:Nunito,sans-serif;font-weight:800;font-size:1rem;color:<?= $v2dark ?>;white-space:nowrap;flex-shrink:0;letter-spacing:-0.01em;}
#<?= $uid ?>-brand span{color:<?= $v2btn ?>;}
.<?= $uid ?>-v2 h2{font-family:Nunito,sans-serif;font-size:26px;font-weight:800;color:#111827;margin:0 0 0.6rem;line-height:1.2;letter-spacing:0;}
.<?= $uid ?>-v2pill{align-self:flex-start;display:inline-flex;align-items:center;gap:0.4rem;background:<?= $v2tint ?>;color:<?= $v2dark ?>;border-radius:99px;padding:0.3rem 0.8rem;font-size:0.75rem;font-weight:700;margin-bottom:1rem;}
.<?= $uid ?>-v2sub{color:#4b5563;font-size:0.92rem;margin:0 0 1.1rem;line-height:1.6;}
.<?= $uid ?>-v2sum{display:grid;grid-template-columns:1fr 1fr;gap:0.9rem 1rem;border:1px solid <?= $bc ?>;border-radius:10px;padding:1rem 1.1rem;margin-bottom:0.9rem;}
.<?= $uid ?>-v2sum span,.<?= $uid ?>-v2stat span{display:block;font-size:0.68rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:<?= $mc ?>;margin-bottom:0.15rem;}
.<?= $uid ?>-v2stat span{text-transform:none;letter-spacing:0;font-weight:500;font-size:0.78rem;}
.<?= $uid ?>-v2sum b{font-size:0.92rem;font-weight:600;color:<?= $tc ?>;}
.<?= $uid ?>-v2stats{display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;margin-bottom:0.9rem;}
.<?= $uid ?>-v2stat{background:#f3f4f6;border-radius:10px;padding:0.85rem 1rem;}
.<?= $uid ?>-v2stat b{font-size:1.25rem;font-weight:800;color:<?= $v2dark ?>;}
.<?= $uid ?>-v2promo{display:flex;align-items:center;gap:0.9rem;background:<?= $v2dark ?>;color:#fff;border-radius:10px;padding:1rem 1.1rem;margin-bottom:0.9rem;}
.<?= $uid ?>-v2promo .ic{flex-shrink:0;width:2.4rem;height:2.4rem;border-radius:50%;background:rgba(255,255,255,0.14);display:flex;align-items:center;justify-content:center;}
.<?= $uid ?>-v2promo b{display:block;font-size:0.95rem;}
.<?= $uid ?>-v2promo small{display:block;font-size:0.82rem;opacity:0.85;line-height:1.45;}
.<?= $uid ?>-btn.<?= $uid ?>-v2btn{background:<?= $v2btn ?>!important;width:100%!important;font-size:1rem!important;padding:0.95rem 1rem!important;font-weight:700!important;border-radius:8px!important;}
.<?= $uid ?>-v2fine{text-align:center;color:#6b7280;font-size:0.78rem;line-height:1.55;margin:0.85rem 0 0;}
.<?= $uid ?>-v2lbl{display:block;font-size:0.85rem;font-weight:600;color:<?= $tc ?>;margin:0.9rem 0 0.4rem;}
.<?= $uid ?>-v2 .<?= $uid ?>-input{margin-bottom:1rem;font-size:1rem!important;padding:0.85rem 1rem!important;border-radius:8px!important;}
.<?= $uid ?>-v2incl{background:<?= $v2tint ?>;border-radius:10px;padding:1rem 1.1rem;margin-top:1rem;}
.<?= $uid ?>-v2incl div:first-child{font-size:0.7rem;font-weight:800;letter-spacing:0.07em;text-transform:uppercase;color:<?= $v2dark ?>;margin-bottom:0.5rem;}
.<?= $uid ?>-v2incl p{margin:0.35rem 0;font-size:0.9rem;font-weight:600;color:<?= $tc ?>;display:flex;gap:0.6rem;align-items:baseline;}
.<?= $uid ?>-v2incl i{color:<?= $v2btn ?>;font-size:0.8rem;}
.<?= $uid ?>-v2tel{display:flex;border:1px solid <?= $bc ?>;border-radius:8px;overflow:hidden;margin-bottom:1rem;transition:border-color .2s,box-shadow .2s;}
.<?= $uid ?>-v2tel:focus-within{border-color:<?= $accent ?>;box-shadow:0 0 0 3px <?= $accent ?>22;}
.<?= $uid ?>-v2tel span{background:#f3f4f6;border-right:1px solid <?= $bc ?>;padding:0.85rem 0.9rem;font-weight:700;font-size:0.9rem;color:#374151;white-space:nowrap;}
.<?= $uid ?>-v2tel input{flex:1;min-width:0;border:none!important;outline:none!important;box-shadow:none!important;padding:0.85rem 1rem!important;font-size:1rem!important;font-family:inherit!important;color:<?= $tc ?>!important;background:#fff!important;margin:0!important;}
.<?= $uid ?>-v2err .<?= $uid ?>-v2tel,.<?= $uid ?>-v2err.<?= $uid ?>-input{border-color:#dc2626!important;}
.<?= $uid ?>-v2msg{display:block;color:#dc2626;font-size:0.78rem;font-weight:600;margin:-0.6rem 0 0.9rem;}
.<?= $uid ?>-v2link{display:block;margin:0.9rem auto 0;background:none!important;border:none!important;color:<?= $v2btn ?>!important;font-weight:600!important;font-size:0.85rem!important;text-decoration:underline!important;cursor:pointer!important;padding:0!important;font-family:inherit!important;box-shadow:none!important;}
.<?= $uid ?>-v2doc{border:1px solid <?= $bc ?>;border-radius:10px;padding:1rem 1.1rem;margin-top:1.25rem;}
.<?= $uid ?>-v2doc .top{display:flex;align-items:center;gap:0.75rem;padding-bottom:0.8rem;border-bottom:1px solid <?= $bc ?>;margin-bottom:0.7rem;}
.<?= $uid ?>-v2av{display:flex;flex-shrink:0;}
.<?= $uid ?>-v2av em{font-style:normal;width:2.4rem;height:2.4rem;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:0.78rem;font-weight:800;background:<?= $v2tint ?>;color:<?= $v2dark ?>;border:2px solid #fff;}
.<?= $uid ?>-v2av em+em{margin-left:-0.6rem;background:<?= $v2dark ?>;color:#fff;}
.<?= $uid ?>-v2av em.ph{background:#e5e7eb;overflow:hidden;padding:0;}
.<?= $uid ?>-v2av em.ph img{width:100%!important;height:100%!important;object-fit:cover;object-position:center 20%;display:block;margin:0!important;border-radius:50%;max-width:none!important;}
.<?= $uid ?>-v2doc b{display:block;font-size:0.9rem;color:<?= $tc ?>;}
.<?= $uid ?>-v2doc small{color:<?= $mc ?>;font-size:0.8rem;}
.<?= $uid ?>-v2doc p{margin:0.3rem 0;font-size:0.82rem;color:#374151;display:flex;gap:0.6rem;align-items:baseline;}
.<?= $uid ?>-v2doc p i{color:<?= $v2btn ?>;width:0.9rem;text-align:center;}
.<?= $uid ?>-v2donehd{display:flex;align-items:center;gap:0.9rem;margin-bottom:0.8rem;}
.<?= $uid ?>-v2donehd .ok{flex-shrink:0;width:3rem;height:3rem;border-radius:50%;background:<?= $v2tint ?>;color:<?= $v2btn ?>;display:flex;align-items:center;justify-content:center;font-size:1.1rem;}
.<?= $uid ?>-v2donehd h2{margin:0;}
.<?= $uid ?>-v2 h3{font-size:1.05rem;font-weight:800;color:<?= $tc ?>;margin:1.25rem 0 0.75rem;line-height:1.35;}
.<?= $uid ?>-v2ba{border:1px solid <?= $bc ?>;border-radius:10px;overflow:hidden;margin-bottom:0.75rem;}
.<?= $uid ?>-v2ba .pics{display:grid;grid-template-columns:1fr 1fr;height:140px;}
.<?= $uid ?>-v2ba .pics div{position:relative;background:#e5e7eb;}
.<?= $uid ?>-v2ba .pics div+div{background:<?= $v2tint ?>;}
.<?= $uid ?>-v2ba .pics em{position:absolute;left:0.6rem;bottom:0.6rem;background:#fff;border-radius:4px;padding:0.15rem 0.5rem;font-style:normal;font-size:0.72rem;font-weight:700;color:#374151;}
.<?= $uid ?>-v2ba .cap{padding:0.65rem 0.9rem;font-size:0.82rem;color:#374151;}
.<?= $uid ?>-v2call{display:block;text-align:center;margin-top:1rem;color:<?= $v2btn ?>!important;font-weight:600;font-size:0.9rem;text-decoration:none!important;}
<?php endif; ?>
</style>
<?php if ( ! empty( $s['alg_hide_page_header'] ) ): ?><style>header,#masthead,.site-header,.header-wrap,.header-main,[role="banner"]{display:none!important;}</style><?php endif; ?>

<div id="<?= $uid ?>-wrap"<?= $v2 ? ' class="' . $uid . '-v2mode"' : '' ?>>
  <div id="<?= $uid ?>-topbar">
    <div id="<?= $uid ?>-topbar-inner">
      <?php if ( $v2 ):
          $bw = preg_split( '/\s+/', trim( $v2_clinic ) );
          $bl = count( $bw ) > 1 ? array_pop( $bw ) : '';
          echo '<div id="' . $uid . '-brand">' . esc_html( implode( ' ', $bw ) ) . ( $bl !== '' ? ' <span>' . esc_html( $bl ) . '</span>' : '' ) . '</div>';
      endif; ?>
      <div id="<?= $uid ?>-counter"></div>
      <div id="<?= $uid ?>-prog-wrap"><div id="<?= $uid ?>-prog-bar"></div></div>
      <div id="<?= $uid ?>-trust">Free &middot; No Obligation</div>
    </div>
  </div>

  <div id="<?= $uid ?>-grid">
    <div>
      <div id="<?= $uid ?>-outer">
        <div id="<?= $uid ?>-slider">
        <?php foreach ( $steps as $i => $step ):
            $type = $step['type'] ?? 'yesno';
            $fk   = esc_attr( $step['field_key'] ?? '' );
            $qlbl = esc_attr( $step['question'] ?? $step['title'] ?? '' );
            echo '<div class="' . $uid . '-step" data-index="' . $i . '" data-type="' . esc_attr( $type ) . '" data-key="' . $fk . '" data-label="' . $qlbl . '">';

            // ── INTRO ──────────────────────────────────────────────
            if ( $type === 'intro' ) {
                $bullets = array_filter( array_map( 'trim', explode( "\n", $step['bullets'] ?? '' ) ) );
                echo '<div style="display:inline-flex;align-items:center;gap:0.5rem;background:rgba(0,0,0,0.055);border-radius:99px;padding:0.3rem 0.9rem;margin-bottom:1.5rem;">';
                echo '<span style="width:6px;height:6px;border-radius:50%;background:' . $accent . ';display:inline-block;"></span>';
                echo '<span style="font-size:0.75rem;font-weight:600;color:' . $tc . ';letter-spacing:0.04em;">Invisalign Assessment</span>';
                echo '</div>';
                echo '<h1 style="font-size:clamp(2rem,5vw,3rem);font-weight:800;color:' . $tc . ';margin:0 0 1rem;line-height:1.15;letter-spacing:-0.03em;">' . esc_html( $step['title'] ?? '' ) . '</h1>';
                if ( ! empty( $step['subtitle'] ) ) {
                    echo '<p style="font-size:1rem;color:' . esc_attr($s['muted_color']) . ';margin:0 0 2rem;line-height:1.7;max-width:460px;">' . esc_html( $step['subtitle'] ) . '</p>';
                }
                if ( $bullets ) {
                    echo '<div style="margin-bottom:2rem;">';
                    foreach ( $bullets as $b ) {
                        echo '<div style="display:flex;align-items:flex-start;gap:0.75rem;padding:0.55rem 0;border-bottom:1px solid ' . esc_attr($s['border_color']) . ';">';
                        echo '<i class="fa-solid fa-check" style="color:' . $accent . ';font-size:0.8rem;margin-top:0.25rem;flex-shrink:0;"></i>';
                        echo '<span style="color:' . $tc . ';font-size:0.9rem;line-height:1.55;">' . esc_html( $b ) . '</span>';
                        echo '</div>';
                    }
                    echo '</div>';
                }
                echo '<button class="' . $uid . '-btn" style="font-size:1rem;padding:0.95rem 2.5rem;" onclick="' . $uid . 'go(' . ( $i + 1 ) . ')">' . esc_html( $step['btn_text'] ?? 'Start' ) . ' <i class="fa-solid fa-arrow-right" style="font-size:0.85em;"></i></button>';
                echo '<div style="margin-top:0.75rem;font-size:0.78rem;color:' . esc_attr($s['muted_color']) . ';">Personalized based on your answers &middot; Free &middot; No obligation</div>';
                // Optional microcopy (off by default)
                if ( ( $step['micro_show'] ?? '0' ) === '1' && ! empty( $step['micro_text'] ) ) {
                    echo '<div style="margin-top:0.4rem;font-size:0.78rem;color:' . esc_attr($s['muted_color']) . ';line-height:1.55;">' . esc_html( $step['micro_text'] ) . '</div>';
                }
                // Optional trust strip (off by default)
                if ( ( $step['trust_show'] ?? '0' ) === '1' && ! empty( $step['trust_text'] ) ) {
                    echo '<div style="margin-top:1rem;padding-top:0.9rem;border-top:1px solid ' . esc_attr($s['border_color']) . ';font-size:0.78rem;color:' . esc_attr($s['muted_color']) . ';font-weight:600;letter-spacing:0.01em;">' . esc_html( $step['trust_text'] ) . '</div>';
                }
            }

            // ── YES / NO ───────────────────────────────────────────
            elseif ( $type === 'yesno' ) {
                if ( $i > 0 ) echo '<div class="' . $uid . '-backrow"><button class="' . $uid . '-ghost" onclick="' . $uid . 'go(' . ( $i - 1 ) . ')"><i class="fa-solid fa-arrow-left" style="font-size:0.8em;"></i> Go back</button></div>';
                $has_hint = ! empty( $step['hint'] );
                echo '<h2 style="font-size:clamp(1.4rem,3.5vw,2rem);font-weight:700;color:' . esc_attr($s['text_color']) . ';margin:0 0 ' . ( $has_hint ? '0.5rem' : '1.5rem' ) . ';line-height:1.25;letter-spacing:-0.02em;">' . esc_html( $step['question'] ?? '' ) . '</h2>';
                if ( $has_hint ) echo '<p style="color:' . esc_attr($s['muted_color']) . ';font-size:0.875rem;margin:0 0 1.5rem;line-height:1.6;">' . esc_html( $step['hint'] ) . '</p>';
                echo '<div class="' . $uid . '-choices">';
                echo '<div class="' . $uid . '-card" data-value="Yes" onclick="' . $uid . 'yn(this)">Yes</div>';
                echo '<div class="' . $uid . '-card" data-value="No" onclick="' . $uid . 'yn(this)">No</div>';
                echo '</div>';
                echo cfg_alg_nav( $uid, $i, $accent );
            }

            // ── IMAGE CHOICES ──────────────────────────────────────
            elseif ( $type === 'image' ) {
                if ( $i > 0 ) echo '<div class="' . $uid . '-backrow"><button class="' . $uid . '-ghost" onclick="' . $uid . 'go(' . ( $i - 1 ) . ')"><i class="fa-solid fa-arrow-left" style="font-size:0.8em;"></i> Go back</button></div>';
                $has_hint = ! empty( $step['hint'] );
                echo '<h2 style="font-size:clamp(1.4rem,3.5vw,2rem);font-weight:700;color:' . esc_attr($s['text_color']) . ';margin:0 0 ' . ( $has_hint ? '0.5rem' : '1.5rem' ) . ';line-height:1.25;letter-spacing:-0.02em;">' . esc_html( $step['question'] ?? '' ) . '</h2>';
                if ( $has_hint ) echo '<p style="color:' . esc_attr($s['muted_color']) . ';font-size:0.875rem;margin:0 0 1.5rem;line-height:1.6;">' . esc_html( $step['hint'] ) . '</p>';
                $choices = $step['choices'] ?? [];
                $g_class = count( $choices ) >= 4 ? $uid . '-img3' : $uid . '-img2';
                echo '<div class="' . $g_class . '">';
                foreach ( $choices as $c ) {
                    echo '<div class="' . $uid . '-card" data-value="' . esc_attr( $c['label'] ) . '" onclick="' . $uid . 'img(this)">';
                    if ( ! empty( $c['img'] ) ) {
                        echo '<img src="' . esc_url( $c['img'] ) . '" alt="' . esc_attr( $c['label'] ) . '" style="width:80px;height:80px;object-fit:contain;display:block;"/>';
                    } else {
                        $fa_icon = cfg_alg_choice_icon( $c['label'] ?? '' );
                        echo '<i class="fa-solid ' . esc_attr( $fa_icon ) . '" style="font-size:1.35rem;color:' . $accent . ';"></i>';
                    }
                    echo '<div style="font-size:0.8rem;font-weight:600;color:' . esc_attr($s['text_color']) . ';line-height:1.3;">' . esc_html( $c['label'] ) . '</div>';
                    echo '</div>';
                }
                echo '</div>';
                echo cfg_alg_nav( $uid, $i, $accent );
            }

            // ── CONTENT / OFFER ────────────────────────────────────
            elseif ( $type === 'content' ) {
                if ( $i > 0 ) echo '<div class="' . $uid . '-backrow"><button class="' . $uid . '-ghost" onclick="' . $uid . 'go(' . ( $i - 1 ) . ')"><i class="fa-solid fa-arrow-left" style="font-size:0.8em;"></i> Go back</button></div>';
                $bullets = array_filter( array_map( 'trim', explode( "\n", $step['bullets'] ?? '' ) ) );
                // Pill badge label above heading (re-uses title if bullets exist to frame it as a benefit screen)
                if ( $bullets ) {
                    echo '<div style="display:inline-flex;align-items:center;gap:0.35rem;background:' . $accent . '1a;border:1px solid ' . $accent . '33;border-radius:9999px;padding:0.3rem 0.85rem;font-size:0.72rem;font-weight:700;color:' . $accent . ';text-transform:uppercase;letter-spacing:0.06em;margin-bottom:0.875rem;">';
                    echo '<i class="fa-solid fa-gift" style="font-size:0.65rem;"></i> ' . esc_html( $step['title'] ?? 'Special Offer' ) . '</div>';
                    // Bullets as the hero — big, clear, each on its own line
                    echo '<div style="margin-bottom:1.75rem;">';
                    foreach ( $bullets as $b ) {
                        echo '<div style="display:flex;align-items:flex-start;gap:0.875rem;padding:0.8rem 0;border-bottom:1px solid ' . esc_attr($s['border_color']) . ';">';
                        echo '<div style="flex-shrink:0;width:1.6rem;height:1.6rem;background:' . $accent . '1a;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-top:0.1rem;">';
                        echo '<i class="fa-solid fa-check" style="color:' . $accent . ';font-size:0.7rem;"></i></div>';
                        echo '<span style="color:' . esc_attr($s['text_color']) . ';font-size:1rem;font-weight:500;line-height:1.5;">' . esc_html( $b ) . '</span>';
                        echo '</div>';
                    }
                    echo '</div>';
                } else {
                    echo '<h2 style="font-size:clamp(1.5rem,4vw,2.25rem);font-weight:700;color:' . esc_attr($s['text_color']) . ';margin:0 0 0.6rem;letter-spacing:-0.025em;line-height:1.2;">' . esc_html( $step['title'] ?? '' ) . '</h2>';
                    if ( ! empty( $step['subtitle'] ) ) echo '<p style="color:' . esc_attr($s['muted_color']) . ';margin:0 0 1.75rem;font-size:0.95rem;line-height:1.7;">' . esc_html( $step['subtitle'] ) . '</p>';
                }
                echo '<button class="' . $uid . '-btn" style="font-size:0.975rem;padding:0.875rem 2.25rem;width:100%;box-sizing:border-box;" onclick="' . $uid . 'go(' . ( $i + 1 ) . ')">' . esc_html( $step['btn_text'] ?? 'Continue' ) . ' <i class="fa-solid fa-arrow-right" style="font-size:0.85em;"></i></button>';
            }

            // ── CONTACT FORM ───────────────────────────────────────
            elseif ( $type === 'contact' ) {
                if ( $i > 0 ) echo '<div class="' . $uid . '-backrow"><button class="' . $uid . '-ghost" onclick="' . $uid . 'go(' . ( $i - 1 ) . ')"><i class="fa-solid fa-arrow-left" style="font-size:0.8em;"></i> Go back</button></div>';
                echo '<h2 style="font-size:clamp(1.4rem,3.5vw,2rem);font-weight:700;color:' . esc_attr($s['text_color']) . ';margin:0 0 0.4rem;line-height:1.25;letter-spacing:-0.02em;">' . esc_html( $step['title'] ?? 'Get Your Assessment' ) . '</h2>';
                if ( ! empty( $step['subtitle'] ) ) echo '<p style="color:' . esc_attr($s['muted_color']) . ';margin:0 0 1.75rem;font-size:0.9rem;line-height:1.65;">' . esc_html( $step['subtitle'] ) . '</p>';
                echo '<form id="' . $uid . '-form" novalidate>';
                echo '<input type="hidden" name="action" value="cfg_aligner_submit"/>';
                echo '<input type="hidden" name="alg_nonce" value="' . $nonce . '"/>';
                echo '<input type="hidden" name="alg_answers" id="' . $uid . '-ans" value=""/>';
                if ( $honeypot ) echo '<input type="text" name="alg_hp" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;height:0;overflow:hidden;"/>';
                $alg_lbl_style = 'display:block;margin-bottom:0.35rem;font-size:0.72rem;font-weight:700;color:' . esc_attr($s['muted_color']) . ';letter-spacing:0.07em;text-transform:uppercase;';
                echo '<div class="' . $uid . '-fgrid" style="margin-bottom:0.875rem;">';
                echo '<div><label for="' . $uid . '-firstName" style="' . $alg_lbl_style . '">First Name <span style="color:' . $accent . '">*</span></label><input id="' . $uid . '-firstName" type="text" name="firstName" autocomplete="given-name" required placeholder="Jane" class="' . $uid . '-input"/></div>';
                echo '<div><label for="' . $uid . '-lastName" style="' . $alg_lbl_style . '">Last Name <span style="color:' . $accent . '">*</span></label><input id="' . $uid . '-lastName" type="text" name="lastName" autocomplete="family-name" required placeholder="Smith" class="' . $uid . '-input"/></div>';
                echo '</div>';
                echo '<div class="' . $uid . '-fgrid" style="margin-bottom:1.75rem;">';
                echo '<div><label for="' . $uid . '-phone" style="' . $alg_lbl_style . '">Phone <span style="color:' . $accent . '">*</span></label><input id="' . $uid . '-phone" type="tel" name="phone" autocomplete="tel" required placeholder="Phone number" class="' . $uid . '-input"/></div>';
                echo '<div><label for="' . $uid . '-email" style="' . $alg_lbl_style . '">Email <span style="color:' . $accent . '">*</span></label><input id="' . $uid . '-email" type="email" name="email" autocomplete="email" required placeholder="jane@example.com" class="' . $uid . '-input"/></div>';
                echo '</div>';
                echo '<div id="' . $uid . '-err" style="display:none;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:0.7rem 0.9rem;color:#dc2626;font-size:0.85rem;margin-bottom:1rem;"></div>';
                echo '<button type="submit" id="' . $uid . '-sbtn" class="' . $uid . '-btn" style="width:100%;font-size:1rem;padding:0.95rem;"><span id="' . $uid . '-slbl">' . esc_html( $step['btn_text'] ?? 'Submit' ) . '</span></button>';
                // Optional CASL/privacy consent line under the submit (off by default)
                if ( ( $step['consent_show'] ?? '0' ) === '1' && ! empty( $step['consent_text'] ) ) {
                    echo '<div style="margin-top:0.85rem;padding:0.7rem 0.9rem;background:rgba(0,0,0,0.025);border:1px solid ' . esc_attr($s['border_color']) . ';border-radius:8px;font-size:0.75rem;color:' . esc_attr($s['muted_color']) . ';line-height:1.55;">' . nl2br( esc_html( $step['consent_text'] ) ) . '</div>';
                }
                // Optional trust strip + quote under the form (off by default)
                if ( ( $step['trust_show'] ?? '0' ) === '1' && ( ! empty( $step['trust_text'] ) || ! empty( $step['trust_quote'] ) ) ) {
                    echo '<div style="margin-top:1rem;padding-top:0.9rem;border-top:1px solid ' . esc_attr($s['border_color']) . ';text-align:center;">';
                    if ( ! empty( $step['trust_text'] ) ) {
                        echo '<div style="font-size:0.8rem;color:' . esc_attr($s['muted_color']) . ';font-weight:600;letter-spacing:0.01em;">' . esc_html( $step['trust_text'] ) . '</div>';
                    }
                    if ( ! empty( $step['trust_quote'] ) ) {
                        echo '<div style="margin-top:0.4rem;font-size:0.78rem;color:' . esc_attr($s['muted_color']) . ';font-style:italic;line-height:1.55;">' . esc_html( $step['trust_quote'] ) . '</div>';
                    }
                    echo '</div>';
                }
                echo '</form>';
            }

            // ── v2 ENDING (preview only) ───────────────────────────
            elseif ( $v2 && $type === 'v2_results' ) { ?>
<div class="<?= $uid ?>-v2">
 <div class="<?= $uid ?>-v2main">
  <div class="<?= $uid ?>-v2pill" style="order:1"><i class="fa-solid fa-check"></i> Assessment complete</div>
  <h2 style="order:2">Good news: cases like yours are commonly treated with Invisalign</h2>
  <p class="<?= $uid ?>-v2sub" style="order:3">Here's what your answers tell us so far.</p>
  <div class="<?= $uid ?>-v2sum" style="order:4">
    <div><span>Alignment</span><b data-v2="teeth_alignment">&mdash;</b></div>
    <div><span>Bite</span><b data-v2="bite_issues">&mdash;</b></div>
    <div><span>Past ortho</span><b data-v2="prev_orthodontic">&mdash;</b></div>
    <div><span>Dental work</span><b data-v2="dental_work">&mdash;</b></div>
  </div>
  <div class="<?= $uid ?>-v2stats" data-v2="stats" style="order:5">
    <div class="<?= $uid ?>-v2stat"><span>Case type</span><b data-v2="case">&mdash;</b></div>
    <div class="<?= $uid ?>-v2stat"><span>Estimated treatment</span><b data-v2="months">&mdash;</b></div>
  </div>
 </div>
 <div class="<?= $uid ?>-v2side">
  <div class="<?= $uid ?>-v2promo" style="order:6"><div class="ic"><i class="fa-solid fa-tag"></i></div><div><b>Your exact price + $1000 certificate</b><small>Ready now. We'll text it to you in seconds.</small></div></div>
  <button type="button" class="<?= $uid ?>-btn <?= $uid ?>-v2btn" style="order:7" onclick="<?= $uid ?>go(<?= $i + 1 ?>)">Get My Price + $1000 Off <i class="fa-solid fa-arrow-right" style="font-size:0.85em;"></i></button>
  <p class="<?= $uid ?>-v2fine" style="order:8">An online guide, not a diagnosis. A dentist confirms your plan at your free 3D iTero scan.</p>
 </div>
</div>
<?php       }
            elseif ( $v2 && $type === 'v2_name' ) { ?>
<div class="<?= $uid ?>-v2">
 <div class="<?= $uid ?>-v2main">
  <div class="<?= $uid ?>-backrow" style="order:1"><button type="button" class="<?= $uid ?>-ghost" onclick="<?= $uid ?>go(<?= $i - 1 ?>)"><i class="fa-solid fa-arrow-left" style="font-size:0.8em;"></i> Back to results</button></div>
  <h2 style="order:2">Who should we prepare this estimate for?</h2>
  <label class="<?= $uid ?>-v2lbl" for="<?= $uid ?>-v2fn" style="order:3">First name</label>
  <input id="<?= $uid ?>-v2fn" type="text" class="<?= $uid ?>-input" style="order:4" placeholder="Jane" autocomplete="given-name" autocapitalize="words" enterkeyhint="next"/>
  <button type="button" class="<?= $uid ?>-btn <?= $uid ?>-v2btn" style="order:5" onclick="<?= $uid ?>v2name()">Continue <i class="fa-solid fa-arrow-right" style="font-size:0.85em;"></i></button>
  <p class="<?= $uid ?>-v2fine" style="order:7"><i class="fa-regular fa-clock"></i> Two quick fields. No account needed.</p>
 </div>
 <div class="<?= $uid ?>-v2side">
  <?php if ( $v2_bullets ): ?><div class="<?= $uid ?>-v2incl" style="order:6">
    <div>Included with your estimate</div>
    <?php foreach ( $v2_bullets as $vb ) echo '<p><i class="fa-solid fa-check"></i> ' . esc_html( $vb ) . '</p>'; ?>
  </div><?php endif; ?>
  <?php echo $v2_doc_card( $uid . '-v2desk', 8 ); ?>
 </div>
</div>
<?php       }
            elseif ( $v2 && $type === 'v2_phone' ) { ?>
<div class="<?= $uid ?>-v2">
 <div class="<?= $uid ?>-v2main">
  <div class="<?= $uid ?>-backrow" style="order:1"><button type="button" class="<?= $uid ?>-ghost" onclick="<?= $uid ?>go(<?= $i - 1 ?>)"><i class="fa-solid fa-arrow-left" style="font-size:0.8em;"></i> Go back</button></div>
  <h2 style="order:2">Where should we text your estimate<span class="<?= $uid ?>-v2fnwrap">, <span class="<?= $uid ?>-v2fname"></span></span>?</h2>
  <label class="<?= $uid ?>-v2lbl" for="<?= $uid ?>-v2ph" style="order:3">Mobile number</label>
  <div id="<?= $uid ?>-v2phwrap" style="order:4"><div class="<?= $uid ?>-v2tel"><span>CA +1</span><input id="<?= $uid ?>-v2ph" type="text" inputmode="tel" autocomplete="tel-national" placeholder="(519) 555-0123" maxlength="16" enterkeyhint="send"/></div></div>
  <div id="<?= $uid ?>-v2emwrap" style="display:none;order:5"><label class="<?= $uid ?>-v2lbl" for="<?= $uid ?>-v2em" style="margin-top:0;">Email (optional)</label><input id="<?= $uid ?>-v2em" type="email" class="<?= $uid ?>-input" placeholder="jane@example.com" autocomplete="email"/></div>
  <button type="button" class="<?= $uid ?>-btn <?= $uid ?>-v2btn" style="order:6" onclick="<?= $uid ?>v2phone()"><i class="fa-regular fa-comment"></i> <?= esc_html( $v2_contact['btn_text'] ?? 'Text Me My Estimate' ) ?></button>
  <?php if ( $v2_note !== '' ): ?><p class="<?= $uid ?>-v2fine" style="order:7"><i class="fa-solid fa-lock"></i> <?= esc_html( $v2_note ) ?></p><?php endif; ?>
  <button type="button" id="<?= $uid ?>-v2emlink" class="<?= $uid ?>-v2link" style="order:8" onclick="<?= $uid ?>v2email()">+ Also email me a copy (optional)</button>
 </div>
 <div class="<?= $uid ?>-v2side">
  <?php echo $v2_doc_card( '', 9 ); ?>
  <?php if ( $v2_bullets ): ?><div class="<?= $uid ?>-v2incl <?= $uid ?>-v2desk" style="order:10">
    <div>Included with your estimate</div>
    <?php foreach ( $v2_bullets as $vb ) echo '<p><i class="fa-solid fa-check"></i> ' . esc_html( $vb ) . '</p>'; ?>
  </div><?php endif; ?>
 </div>
</div>
<?php       }
            elseif ( $v2 && $type === 'v2_done' ) {
                $short = trim( preg_replace( '/\s+(Dentistry|Dental Centre|Dental Center|Dental Studio|Family Dental|Dental)$/i', '', $v2_clinic ) ); ?>
<div class="<?= $uid ?>-v2">
 <div class="<?= $uid ?>-v2main">
  <div class="<?= $uid ?>-v2donehd" style="order:1"><div class="ok"><i class="fa-solid fa-check"></i></div><h2>Your estimate is on its way<span class="<?= $uid ?>-v2fnwrap">, <span class="<?= $uid ?>-v2fname"></span></span></h2></div>
  <p class="<?= $uid ?>-v2sub" style="order:2">Check your messages. It'll arrive within a minute from <?= esc_html( $v2_clinic ) ?><?= $v2_sms !== '' ? ' at ' . esc_html( $v2_sms ) : '' ?>.</p>
  <?php if ( $v2_phone !== '' ): ?>
  <a class="<?= $uid ?>-v2call" style="order:7" href="<?= esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $v2_phone ) ) ?>"><i class="fa-solid fa-phone"></i> Questions? Call <?= esc_html( $v2_phone ) ?></a>
  <?php endif; ?>
 </div>
 <div class="<?= $uid ?>-v2side">
  <?php if ( $v2_ba ): ?>
  <h3 style="order:3">While you wait, see real <?= esc_html( $short ) ?> results</h3>
  <div class="<?= $uid ?>-v2bas" style="order:4">
  <?php foreach ( $v2_ba as $ba ): ?>
  <div class="<?= $uid ?>-v2ba"><div class="pics"><div><img src="<?= esc_url( $ba[0] ) ?>" alt="Before" loading="lazy"/><em>Before</em></div><div><img src="<?= esc_url( $ba[1] ) ?>" alt="After" loading="lazy"/><em>After</em></div></div><?php if ( $ba[2] !== '' ): ?><div class="cap"><?= esc_html( $ba[2] ) ?></div><?php endif; ?></div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ( $v2_gallery !== '' ): ?>
  <a class="<?= $uid ?>-btn <?= $uid ?>-v2btn" style="order:6" href="<?= esc_url( $v2_gallery ) ?>">See all before &amp; afters <i class="fa-solid fa-arrow-right" style="font-size:0.85em;"></i></a>
  <?php endif; ?>
 </div>
</div>
<?php       }

            echo '</div>'; // close step
        endforeach; ?>

        </div><!-- /slider -->
      </div><!-- /outer -->
    </div><!-- /main col -->

    <!-- Sidebar -->
    <div id="<?= $uid ?>-sidebar">
      <div id="<?= $uid ?>-sb-intro" class="<?= $uid ?>-scard">
        <div class="<?= $uid ?>-scard-hd">
          <i class="fa-regular fa-clipboard"></i>
          <span>Your Assessment</span>
        </div>
        <div class="<?= $uid ?>-scard-bd">
          <?php
          $alg_preview = [];
          foreach ( $steps as $pst ) {
              if ( in_array( $pst['type'] ?? '', ['yesno','image'] ) && ! empty( $pst['question'] ) ) {
                  $alg_preview[] = $pst['question'];
              }
          }
          foreach ( array_slice( $alg_preview, 0, 5 ) as $pv ):
          ?>
          <div style="display:flex;align-items:flex-start;gap:0.6rem;padding:0.55rem 0;border-bottom:1px solid <?= esc_attr($s['border_color']) ?>;">
            <i class="fa-regular fa-circle-check" style="color:<?= esc_attr($s['muted_color']) ?>;font-size:0.8rem;margin-top:0.15rem;flex-shrink:0;"></i>
            <span style="font-size:0.82rem;color:<?= $tc ?>;line-height:1.45;"><?= esc_html($pv) ?></span>
          </div>
          <?php endforeach; ?>
          <div style="padding:0.65rem 0 0.35rem;display:flex;align-items:center;gap:0.4rem;font-size:0.73rem;color:<?= esc_attr($s['muted_color']) ?>;">
            <i class="fa-solid fa-circle" style="font-size:4px;"></i>
            Assessment accuracy improves with each step
          </div>
        </div>
      </div>
      <div id="<?= $uid ?>-sb-profile" class="<?= $uid ?>-scard" style="display:none;margin-top:1.25rem;">
        <div class="<?= $uid ?>-scard-hd">
          <i class="fa-regular fa-user"></i>
          <span>Your Profile</span>
        </div>
        <div class="<?= $uid ?>-scard-bd" id="<?= $uid ?>-chips">
          <div style="padding:0.75rem 0;font-size:0.82rem;color:<?= esc_attr($s['muted_color']) ?>;font-style:italic;">Your answers will appear here.</div>
        </div>
      </div>
    </div><!-- /sidebar -->

  </div><!-- /grid -->
</div><!-- /wrap -->
<script>
(function(){
    var uid     = '<?= $uid ?>';
    var cur     = 0;
    var total   = <?= (int)$total ?>;
    var answers     = {};
    var labels      = {};
    var answerOrder = [];
    var acc     = '<?= esc_js($accent) ?>';
    var ajaxUrl = '<?= esc_js($ajax) ?>';
    var surl    = '<?= $surl ?>';
    var sTxt    = '<?= $submit_txt ?>';

    var wrap   = document.getElementById(uid+'-wrap');
    var outer  = document.getElementById(uid+'-outer');
    var slider = document.getElementById(uid+'-slider');
    var steps  = Array.from(document.querySelectorAll('.'+uid+'-step'));

    steps.forEach(function(s){ var k=s.dataset.key; var l=s.dataset.label; if(k&&l) labels[k]=l; });

    function setH(){ outer.style.height = steps[cur].offsetHeight+'px'; }
    slider.addEventListener('transitionend', function(e){ if(e.target===slider) setH(); });
    function fixLayout(){
        var ow = outer ? outer.offsetWidth : 0;
        if(!ow) return;
        var narrow = ow < 420;
        // Image choice grids: force 1-col on narrow containers regardless of media query
        wrap.querySelectorAll('.'+uid+'-img2,.'+uid+'-img3').forEach(function(g){
            g.style.gridTemplateColumns = narrow ? '1fr' : '';
            g.querySelectorAll('.'+uid+'-card').forEach(function(c){
                c.style.flexDirection   = narrow ? 'row'         : '';
                c.style.justifyContent  = narrow ? 'flex-start'  : '';
                c.style.textAlign       = narrow ? 'left'        : '';
                c.style.minHeight       = narrow ? 'unset'       : '';
                c.style.padding         = narrow ? '0.85rem 1rem': '';
                c.style.gap             = narrow ? '0.75rem'     : '';
            });
        });
        // Nav buttons: full-width on narrow containers
        wrap.querySelectorAll('.'+uid+'-navrow').forEach(function(r){
            r.style.justifyContent = narrow ? 'stretch' : '';
            r.querySelectorAll('.'+uid+'-btn').forEach(function(b){
                b.style.width = narrow ? '100%' : '';
            });
        });
        // Re-measure outer height after layout changes
        setH();
    }
    window.addEventListener('resize', function(){
        slider.style.transition='none';
        slider.style.transform='translateX(-'+(cur*100)+'%)';
        setTimeout(function(){ slider.style.transition=''; setH(); fixLayout(); }, 10);
    });

    /* ── Conversion tracking ── */
    var _cfgSidAligner = sessionStorage.getItem('cfg_sid_aligner') || (function(){ var id=Math.random().toString(36).slice(2)+Date.now().toString(36); sessionStorage.setItem('cfg_sid_aligner',id); return id; })();
    function cfgTrAligner(ev,sk){ if(<?= $v2 ? 'true' : 'false' ?>) return; /* v2 preview records nothing */ var fd=new FormData(); fd.append('action','cfg_track'); fd.append('form_type','aligner'); fd.append('event_type',ev); fd.append('step_key',sk||''); fd.append('session_id',_cfgSidAligner); fd.append('page_id',<?= cfg_page_id_js() ?>); fd.append('page_url',location.href.split('#')[0]); fetch(ajaxUrl,{method:'POST',body:fd}).catch(function(){}); }
    if (!sessionStorage.getItem('cfg_v_aligner')) { sessionStorage.setItem('cfg_v_aligner','1'); cfgTrAligner('view',''); }
    var _cfgAlgStarted=false;

    function goTo(n){
        if(n<0||n>=total) return;
        // Block forward navigation on choice steps when nothing is selected
        if (n > cur) {
            var curStep = steps[cur];
            if (curStep) {
                var cards = curStep.querySelectorAll('.'+uid+'-card');
                if (cards.length > 0 && !curStep.querySelector('.'+uid+'-card.alg-sel')) {
                    var grid = curStep.querySelector('.'+uid+'-choices,.'+uid+'-img2,.'+uid+'-img3');
                    if (grid) { grid.style.animation='none'; void grid.offsetWidth; grid.style.animation=uid+'_shake 0.4s ease'; }
                    return;
                }
            }
        }
        if (!_cfgAlgStarted && n > 0) { _cfgAlgStarted=true; cfgTrAligner('start','step_0'); }
        if (n > 0) { var _sk = steps[n] ? (steps[n].dataset.key||('step_'+n)) : ('step_'+n); cfgTrAligner('step',_sk); }
        cur=n;
        if(steps[cur] && steps[cur].dataset.type==='v2_results') v2Results();
        if(steps[cur] && (steps[cur].dataset.type==='v2_name'||steps[cur].dataset.type==='v2_phone')){
            var _fi=document.getElementById(uid+(steps[cur].dataset.type==='v2_name'?'-v2fn':'-v2ph'));
            setTimeout(function(){ try{ _fi.focus({preventScroll:true}); }catch(e){} }, 460);
        }
        slider.style.transform='translateX(-'+(cur*100)+'%)';
        updateProg();
        updateSidebar();
        wrap.scrollIntoView({behavior:'smooth',block:'start'});
        setTimeout(setH, 450); // fallback: update outer height if transitionend doesn't fire
    }

    function updateProg(){
        var bar=document.getElementById(uid+'-prog-bar');
        var ctr=document.getElementById(uid+'-counter');
        if(cur===0){ wrap.classList.remove(uid+'-v2end'); if(bar) bar.style.width='0%'; if(ctr) ctr.textContent=''; return; }
        var pct=Math.round((cur/(total-1))*100);
        var _v2l={v2_results:'Your results',v2_name:'Almost done',v2_phone:'Last step',v2_done:'Done'};
        var _t=steps[cur]?steps[cur].dataset.type:'';
        wrap.classList.toggle(uid+'-v2end', !!_v2l[_t]);
        if(_v2l[_t]){ if(bar) bar.style.width=pct+'%'; if(ctr) ctr.textContent=_v2l[_t]; return; }
        if(bar) bar.style.width=pct+'%';
        var _qTotal=steps.filter(function(st){ return st.dataset.type.indexOf('v2_')!==0; }).length-1;
        if(ctr) ctr.textContent='Step '+cur+' of '+_qTotal;
    }

    function updateSidebar(){
        var intro=document.getElementById(uid+'-sb-intro');
        var profile=document.getElementById(uid+'-sb-profile');
        if(!intro||!profile) return;
        if(cur===0){ intro.style.display='block'; profile.style.display='none'; }
        else { intro.style.display='none'; profile.style.display='block'; renderChips(); }
    }

    function renderChips(){
        var box=document.getElementById(uid+'-chips');
        if(!box) return;
        if(!answerOrder.length){ box.innerHTML='<div style="padding:0.75rem 0;font-size:0.82rem;color:<?= esc_js($s['muted_color']) ?>;font-style:italic;">Your answers will appear here.</div>'; return; }
        var html='';
        answerOrder.forEach(function(k,idx){
            html+='<div class="'+uid+'-chip"><span class="'+uid+'-chip-k">Q'+(idx+1)+':</span><span class="'+uid+'-chip-v">'+answers[k]+'</span></div>';
        });
        box.innerHTML=html;
    }

    window[uid+'go']  = goTo;

    window[uid+'yn'] = function(card){
        var step=card.closest('.'+uid+'-step');
        var key=step.dataset.key;
        step.querySelectorAll('.'+uid+'-card').forEach(function(c){ c.classList.remove('alg-sel'); });
        card.classList.add('alg-sel');
        if(key){ if(answerOrder.indexOf(key)<0) answerOrder.push(key); answers[key]=card.dataset.value; }
        setTimeout(function(){ goTo(cur+1); }, 360);
    };

    window[uid+'img'] = function(card){
        var step=card.closest('.'+uid+'-step');
        var key=step.dataset.key;
        step.querySelectorAll('.'+uid+'-card').forEach(function(c){ c.classList.remove('alg-sel'); });
        card.classList.add('alg-sel');
        if(key){ if(answerOrder.indexOf(key)<0) answerOrder.push(key); answers[key]=card.dataset.value; }
        setTimeout(function(){ goTo(cur+1); }, 400);
    };

    /* ── v2 ending (preview only: nothing is saved or sent) ── */
    function v2Set(k,v){ wrap.querySelectorAll('[data-v2="'+k+'"]').forEach(function(el){ el.textContent=v; }); }
    function v2Results(){
        var al=answers.teeth_alignment||'', bi=answers.bite_issues||'';
        var noBite=(!bi||/none/i.test(bi));
        v2Set('teeth_alignment', al||'\u2014');
        v2Set('bite_issues', noBite?'No bite issues':bi);
        v2Set('prev_orthodontic', answers.prev_orthodontic==='Yes'?'Yes':'None');
        v2Set('dental_work', answers.dental_work==='Yes'?'Yes':'None');
        var map=<?= $v2 ? wp_json_encode( $v2_cases_js ?: new stdClass() ) : '{}' ?>, bite=<?= $v2 ? wp_json_encode( $v2_bite_js ) : 'null' ?>;
        var c=map[al.toLowerCase()]||null;
        if(c && !noBite && bite && /^mild$/i.test(c[0])) c=bite;
        var st=wrap.querySelector('[data-v2="stats"]');
        if(c){ v2Set('case',c[0]); v2Set('months',c[1]); if(st) st.style.display=''; } else if(st){ st.style.display='none'; }
    }
    function v2Err(el,msg){
        var box=el.closest('#'+uid+'-v2phwrap')||el;
        box.classList.add(uid+'-v2err');
        var m=box.nextElementSibling;
        if(!m||!m.classList.contains(uid+'-v2msg')){ m=document.createElement('span'); m.className=uid+'-v2msg'; box.parentNode.insertBefore(m,box.nextSibling); }
        m.textContent=msg;
        box.classList.remove('cfg-shake'); void box.offsetWidth; box.classList.add('cfg-shake');
        try{ el.focus(); }catch(e){}
        setH();
    }
    function v2Clear(el){
        var box=el.closest('#'+uid+'-v2phwrap')||el;
        box.classList.remove(uid+'-v2err');
        var m=box.nextElementSibling; if(m&&m.classList.contains(uid+'-v2msg')){ m.remove(); setH(); }
    }
    var v2fn=document.getElementById(uid+'-v2fn'), v2ph=document.getElementById(uid+'-v2ph'), v2em=document.getElementById(uid+'-v2em');
    wrap.querySelectorAll('.'+uid+'-v2fnwrap').forEach(function(w){ w.style.display='none'; });
    if(v2fn){
        v2fn.addEventListener('input',function(){ v2Clear(v2fn); });
        v2fn.addEventListener('keydown',function(e){ if(e.key==='Enter'){ e.preventDefault(); window[uid+'v2name'](); } });
    }
    if(v2ph){
        v2ph.addEventListener('input',function(){
            v2Clear(v2ph);
            var d=v2ph.value.replace(/\D/g,''); if(d.length===11&&d.charAt(0)==='1') d=d.slice(1); d=d.slice(0,10);
            v2ph.value = d.length>6 ? '('+d.slice(0,3)+') '+d.slice(3,6)+'-'+d.slice(6) : d.length>3 ? '('+d.slice(0,3)+') '+d.slice(3) : d;
        });
        v2ph.addEventListener('keydown',function(e){ if(e.key==='Enter'){ e.preventDefault(); window[uid+'v2phone'](); } });
    }
    if(v2em) v2em.addEventListener('input',function(){ v2Clear(v2em); });
    window[uid+'v2name']=function(){
        var v=v2fn.value.trim();
        if(!v){ v2Err(v2fn,'Please enter your first name.'); return; }
        wrap.querySelectorAll('.'+uid+'-v2fname').forEach(function(sp){ sp.textContent=v; });
        wrap.querySelectorAll('.'+uid+'-v2fnwrap').forEach(function(w){ w.style.display=''; });
        goTo(cur+1);
    };
    window[uid+'v2phone']=function(){
        var d=v2ph.value.replace(/\D/g,'');
        if(d.length!==10){ v2Err(v2ph,'Please enter a 10-digit mobile number.'); return; }
        if(v2em && document.getElementById(uid+'-v2emwrap').style.display!=='none' && v2em.value.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v2em.value.trim())){ v2Err(v2em,'Please enter a valid email address.'); return; }
        goTo(cur+1); // preview: no request is made
    };
    window[uid+'v2email']=function(){
        document.getElementById(uid+'-v2emwrap').style.display='';
        var l=document.getElementById(uid+'-v2emlink'); if(l) l.style.display='none';
        setH(); try{ v2em.focus(); }catch(e){}
    };

    var form=document.getElementById(uid+'-form');
    if(form){
        var errBox=document.getElementById(uid+'-err');
        var sbtn=document.getElementById(uid+'-sbtn');
        var slbl=document.getElementById(uid+'-slbl');
        function showErr(m){ errBox.textContent=m; errBox.style.display='block'; try{ errBox.scrollIntoView({behavior:'smooth',block:'center'}); }catch(e){} }
        function fieldWrap(el){ var p=el.parentNode; while(p && p.tagName==='DIV' && p.parentNode && p.parentNode.classList && p.parentNode.classList.contains(uid+'-fgrid')===false && p.parentNode.tagName==='DIV') break; return (p && p.tagName==='DIV') ? p : el; }
        function markFieldError(el, msg){ var w=fieldWrap(el); if(!w) return; w.classList.add('cfg-field-error'); w.classList.remove('cfg-shake'); void w.offsetWidth; w.classList.add('cfg-shake'); var m=w.querySelector('.cfg-field-msg'); if(!m){ m=document.createElement('span'); m.className='cfg-field-msg'; w.appendChild(m); } m.textContent=msg; }
        function clearFieldError(el){ var w=fieldWrap(el); if(!w) return; w.classList.remove('cfg-field-error'); var m=w.querySelector('.cfg-field-msg'); if(m) m.remove(); }
        function fieldLabel(el){ var id=el.id; if(id){ var l=form.querySelector('label[for="'+id+'"]'); if(l) return l.textContent.trim().replace(/\s*\*\s*$/,''); } return el.placeholder||'This field'; }
        form.querySelectorAll('input,textarea,select').forEach(function(el){ el.addEventListener('input',function(){ clearFieldError(el); }); el.addEventListener('change',function(){ clearFieldError(el); }); });
        form.addEventListener('submit',function(e){
            e.preventDefault();
            errBox.style.display='none';
            var invalid=[];
            // Required: First Name, Last Name, Phone, Email
            ['firstName','lastName','phone','email'].forEach(function(nm){
                var el=form.querySelector('[name="'+nm+'"]'); if(!el) return;
                clearFieldError(el);
                if(!el.value.trim()){ markFieldError(el, fieldLabel(el)+' is required.'); invalid.push(el); }
            });
            // Email format
            var emEl=form.querySelector('input[type="email"]');
            if(emEl && emEl.value.trim() && invalid.indexOf(emEl)===-1){
                if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emEl.value.trim())){
                    markFieldError(emEl, 'Please enter a valid email address (e.g. you@example.com).');
                    invalid.push(emEl);
                }
            }
            // Phone format (any international format)
            var phEl=form.querySelector('input[type="tel"]');
            if(phEl && phEl.value.trim() && invalid.indexOf(phEl)===-1 && !window.cfgPhoneValid(phEl)){
                markFieldError(phEl, 'Please enter a valid phone number.');
                invalid.push(phEl);
            }
            if(invalid.length){
                showErr(invalid.length===1 ? 'Please fix the highlighted field below.' : 'Please fix the '+invalid.length+' highlighted fields below.');
                try{ invalid[0].focus({preventScroll:true}); invalid[0].scrollIntoView({behavior:'smooth',block:'center'}); }catch(e){}
                return;
            }
            var fn=form.querySelector('[name="firstName"]').value;
            var ln=form.querySelector('[name="lastName"]').value;
            var ph=form.querySelector('[name="phone"]').value;
            var em=form.querySelector('[name="email"]').value;
            var ansEl=document.getElementById(uid+'-ans');
            if(ansEl) ansEl.value=JSON.stringify(answers);
            sbtn.disabled=true; slbl.textContent='Sending\u2026';
            var _up=new URLSearchParams(window.location.search);
            var _ss={}; try{_ss=JSON.parse(sessionStorage.getItem('scad_tracking_params')||'{}');}catch(e){}
            function _gp(k){var v='';_up.forEach(function(val,key){if(key.toLowerCase()===k)v=val;});return v||_ss[k]||'';}
            var _fd=new FormData(form);
            ['utmcampaign_custom','utmmedium_custom','utmcontent_custom','utmkeyword_custom','utmterm_custom','gclid_custom'].forEach(function(k){ _fd.append(k,_gp(k)); });
            _fd.append('cfg_landing', <?= cfg_landing_url_js( 'aligner' ) ?>);
            _fd.append('src', (function(){try{return sessionStorage.getItem('lead_src')||'';}catch(e){return '';}})());
            <?= cfg_fresh_nonce_js() ?>
            window.cfgFreshNonce(ajaxUrl, 'cfg_aligner_submit', _fd.get('alg_nonce')).then(function(n){ _fd.set('alg_nonce', n); return fetch(ajaxUrl,{method:'POST',body:_fd}); })
            .then(function(r){ return r.json(); })
            .then(function(res){
                if(res.success){
                    cfgTrAligner('complete','');
                    if(surl){ var _ss2={};try{_ss2=JSON.parse(sessionStorage.getItem('scad_tracking_params')||'{}');}catch(e){}var _up2=new URLSearchParams(window.location.search);function _gp2(k){var v='';_up2.forEach(function(val,key){if(key.toLowerCase()===k)v=val;});return v||_ss2[k]||'';}var _d=surl;['utmcampaign_custom','utmmedium_custom','utmcontent_custom','utmkeyword_custom','utmterm_custom','gclid_custom'].forEach(function(k){var v=_gp2(k);if(v)_d+=(_d.indexOf('?')>=0?'&':'?')+k+'='+encodeURIComponent(v);});window.location.href=_d; }
                    else{
                        form.innerHTML='<div style="text-align:center;padding:2.5rem 0;">'+
                            '<div style="font-size:3.5rem;margin-bottom:1rem;">&#x2705;</div>'+
                            '<h3 style="color:'+acc+';margin:0 0 0.75rem;font-size:1.5rem;">Thank you!</h3>'+
                            '<p style="color:#6b7280;margin:0;font-size:0.95rem;">We\'ll be in touch shortly with your estimate.</p>'+
                            '</div>';
                    }
                } else {
                    showErr(res.data||'Something went wrong. Please try again.');
                    sbtn.disabled=false; slbl.textContent=sTxt;
                }
            })
            .catch(function(){
                showErr('Connection error. Please call us directly.');
                sbtn.disabled=false; slbl.textContent=sTxt;
            });
        });
    }

    setH();
    fixLayout();
    updateProg();
    updateSidebar();
})();
</script>
    <?php
    return ob_get_clean();
}

// Maps choice label text to a FA6 solid icon class
function cfg_alg_choice_icon( $label ) {
    $l = strtolower( trim( $label ) );
    $map = [
        // Bite issues — icons that describe the direction/nature of the problem
        'overbite'        => 'fa-arrow-down',        // upper teeth push down over lower
        'underbite'       => 'fa-arrow-up',           // lower jaw protrudes upward/forward
        'crossbite'       => 'fa-right-left',         // lateral misalignment, teeth cross sides
        'open bite'       => 'fa-arrows-up-down',     // gap between upper and lower teeth
        'openbite'        => 'fa-arrows-up-down',
        // Alignment conditions
        'crowding'        => 'fa-compress',           // teeth compressed/squished together
        'crowded'         => 'fa-compress',
        'spacing'         => 'fa-expand',             // gaps/space between teeth
        'gaps'            => 'fa-expand',
        'straight'        => 'fa-minus',              // already straight/aligned
        // Severity
        'slightly'        => 'fa-circle-half-stroke',
        'moderate'        => 'fa-circle-three-quarters-stroke',
        'severe'          => 'fa-triangle-exclamation',
        // Arch / position
        'upper'           => 'fa-arrow-up',
        'lower'           => 'fa-arrow-down',
        'front'           => 'fa-angles-right',
        'back'            => 'fa-angles-left',
        // Yes / No / Unsure
        'yes'             => 'fa-check',
        'no'              => 'fa-xmark',
        'not sure'        => 'fa-circle-question',
        // Other
        'insurance'       => 'fa-shield-halved',
        'none'            => 'fa-check',
        'implant'         => 'fa-tooth',
        'crown'           => 'fa-tooth',
        'bridge'          => 'fa-tooth',
        'veneer'          => 'fa-tooth',
    ];
    foreach ( $map as $keyword => $icon ) {
        if ( strpos( $l, $keyword ) !== false ) return $icon;
    }
    return 'fa-tooth';
}

// Helper: Next button only — Back is rendered inline above each question
function cfg_alg_nav( $uid, $i, $accent ) {
    $html = '<div class="' . $uid . '-navrow">';
    $html .= '<button class="' . $uid . '-btn" onclick="' . $uid . 'go(' . ( $i + 1 ) . ')">Next <i class="fa-solid fa-arrow-right" style="font-size:0.75em;"></i></button>';
    $html .= '</div>';
    return $html;
}

// ═══════════════════════════════════════════════════════════════
//  ALIGNER QUIZ — AJAX SUBMIT
// ═══════════════════════════════════════════════════════════════
add_action( 'wp_ajax_cfg_aligner_submit',        'cfg_aligner_ajax_submit' );
add_action( 'wp_ajax_nopriv_cfg_aligner_submit', 'cfg_aligner_ajax_submit' );

function cfg_aligner_ajax_submit() {
    if ( ! cfg_verify_public_nonce( $_POST['alg_nonce'] ?? '', 'cfg_aligner_submit' ) ) {
        wp_send_json_error( 'Security check failed. Please refresh and try again.' );
    }

    $s = cfg_get();

    // Honeypot
    if ( $s['spam_honeypot'] === '1' && ! empty( $_POST['alg_hp'] ) ) {
        wp_send_json_error( 'Submission blocked.' );
    }

    // Sanitise
    $first = sanitize_text_field( $_POST['firstName'] ?? '' );
    $last  = sanitize_text_field( $_POST['lastName']  ?? '' );
    $phone = sanitize_text_field( $_POST['phone']     ?? '' );
    $email = sanitize_email(      $_POST['email']     ?? '' );

    if ( empty( $first ) ) wp_send_json_error( 'First name is required.' );
    if ( empty( $last ) )  wp_send_json_error( 'Last name is required.' );
    if ( empty( $phone ) ) wp_send_json_error( 'Phone number is required.' );
    if ( ! is_email( $email ) ) wp_send_json_error( 'A valid email address is required.' );

    if ( empty( $s['ghl_api_key'] ) || empty( $s['ghl_location_id'] ) ) {
        wp_send_json_error( 'Form is not fully configured. Please contact us directly.' );
    }

    // Quiz answers
    $ans_raw = sanitize_text_field( $_POST['alg_answers'] ?? '' );
    $answers = json_decode( wp_unslash( $ans_raw ), true ) ?: [];

    $tags = [ 'invisalign-estimate' ];

    // Custom fields
    $custom = [];
    $custom[] = [ 'key' => 'treatment_type',  'field_value' => 'Invisalign' ];
    $custom[] = [ 'key' => 'latest_form_date','field_value' => current_time( 'M j, Y g:i A' ) ];
    foreach ( $answers as $key => $val ) {
        $custom[] = [ 'key' => sanitize_key( $key ), 'field_value' => sanitize_text_field( $val ) ];
    }
    // Push UTMs with the same mixed-case field keys the plugin auto-provisions
    $_utm_map = [
        // GHL normalizes fieldKey to lowercase on create — even if the field was
        // originally created with mixed case. Push in lowercase to match what's stored.
        'utmcampaign_custom' => 'utmcampaign_custom',
        'utmmedium_custom'   => 'utmmedium_custom',
        'utmcontent_custom'  => 'utmcontent_custom',
        'utmkeyword_custom'  => 'utmkeyword_custom',
        'utmterm_custom'     => 'utmterm_custom',
        'gclid_custom'       => 'gclid_custom',
    ];
    foreach ( $_utm_map as $post_key => $ghl_key ) {
        $val = sanitize_text_field( $_POST[ $post_key ] ?? '' );
        if ( $val !== '' ) $custom[] = [ 'key' => $ghl_key, 'field_value' => $val ];
    }

    $payload = [
        'firstName'  => $first,
        'lastName'   => $last,
        'email'      => $email,
        'phone'      => $phone,
        'locationId' => $s['ghl_location_id'],
        'source'     => 'Aligner Quiz Form',
        'tags'       => $tags,
    ];
    if ( $custom ) $payload['customFields'] = $custom;

    $response = wp_remote_post( 'https://services.leadconnectorhq.com/contacts/upsert', [
        'headers' => [
            'Authorization' => 'Bearer ' . $s['ghl_api_key'],
            'Content-Type'  => 'application/json',
            'Version'       => '2021-07-28',
        ],
        'body'    => wp_json_encode( $payload ),
        'timeout' => 15,
    ] );

    if ( is_wp_error( $response ) ) {
        wp_send_json_error( 'Could not reach the CRM. Please try again.' );
    }

    $code = wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    $ghl_ok = ( $code === 200 || $code === 201 );
    $entry_meta = array_filter( array_merge( $answers, [
        'utm_campaign' => sanitize_text_field( $_POST['utmcampaign_custom'] ?? '' ),
        'utm_medium'   => sanitize_text_field( $_POST['utmmedium_custom']   ?? '' ),
        'utm_content'  => sanitize_text_field( $_POST['utmcontent_custom']  ?? '' ),
        'utm_keyword'  => sanitize_text_field( $_POST['utmkeyword_custom']  ?? '' ),
        'utm_term'     => sanitize_text_field( $_POST['utmterm_custom']     ?? '' ),
        'gclid'        => sanitize_text_field( $_POST['gclid_custom']       ?? '' ),
    ] ) );
    $cfg_landing_url = cfg_lead_landing_url();
    if ( $cfg_landing_url !== '' ) $entry_meta['landing'] = $cfg_landing_url;
    $entry_meta = array_merge( $entry_meta, cfg_lead_src() ); // this visit's traffic source wins
    $entry_meta['_ghl_fields_sent'] = $custom;
    $entry_meta['_ghl_http_code']   = $code;
    $entry_meta['_ghl_response']    = $body;
    error_log( '[CFG Aligner] sent customFields: ' . wp_json_encode( $custom ) );
    error_log( '[CFG Aligner] GHL HTTP ' . $code . ': ' . wp_json_encode( $body ) );
    cfg_log_entry( 'aligner', $first, $last, $email, $phone, $entry_meta, $ghl_ok ? 'ok' : 'error' );

    if ( $ghl_ok ) {
        wp_send_json_success( 'Contact created.' );
    } else {
        $msg = $body['message'] ?? ( 'Unexpected error (HTTP ' . $code . ').' );
        wp_send_json_error( $msg );
    }
}

// ═══════════════════════════════════════════════════════════════
//  IMPLANT ESTIMATOR — SHORTCODE [implant_estimator_ghl]
// ═══════════════════════════════════════════════════════════════
function cfg_imp_hex_to_hsl( $hex ) {
    $hex = ltrim( $hex, '#' );
    if ( strlen( $hex ) === 3 ) { $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2]; }
    $r = hexdec( substr($hex,0,2) ) / 255;
    $g = hexdec( substr($hex,2,2) ) / 255;
    $b = hexdec( substr($hex,4,2) ) / 255;
    $max = max($r,$g,$b); $min = min($r,$g,$b);
    $l   = ($max+$min)/2; $d = $max-$min;
    if ( $d == 0 ) { $h = 0; $s = 0; }
    else {
        $s = $d / (1 - abs(2*$l-1));
        switch ($max) {
            case $r: $h = 60 * fmod(($g-$b)/$d,6); break;
            case $g: $h = 60 * (($b-$r)/$d+2);     break;
            default: $h = 60 * (($r-$g)/$d+4);     break;
        }
        if ($h<0) $h += 360;
    }
    return round($h).' '.round($s*100).'% '.round($l*100).'%';
}

function cfg_imp_sidebar( $uid ) {
    return
      '<div id="'.esc_attr($uid).'-sidebar" style="display:flex;flex-direction:column;gap:1rem;flex-shrink:0;">'
     .'<div style="padding:1rem;border:1px solid hsl(var(--border));border-radius:.75rem;background:hsl(var(--card));">'
     .'<div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.75rem;">'
     .'<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));flex-shrink:0;"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>'
     .'<p style="font-family:Inter,sans-serif;font-size:.7rem;font-weight:500;color:hsl(var(--muted-foreground));text-transform:uppercase;letter-spacing:.05em;">Your Estimate Profile</p>'
     .'</div>'
     .'<div id="'.esc_attr($uid).'-sidebar-tags" class="imp-st-'.esc_attr($uid).'" style="display:flex;flex-wrap:wrap;gap:.375rem;">'
     .'<p style="color:hsl(var(--muted-foreground)/.6);font-size:.8rem;font-family:Inter,sans-serif;">Select your answers to build your estimate</p>'
     .'</div></div>'
     .'<div style="padding:1rem;border:1px solid hsl(var(--border));border-radius:.75rem;background:hsl(var(--card));position:relative;overflow:hidden;">'
     .'<div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.75rem;">'
     .'<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));flex-shrink:0;"><polyline points="22 17 13.5 8.5 8.5 13.5 2 7"/><polyline points="16 17 22 17 22 11"/></svg>'
     .'<p style="font-family:Inter,sans-serif;font-size:.7rem;font-weight:500;color:hsl(var(--muted-foreground));text-transform:uppercase;letter-spacing:.05em;">Likely Treatment Range</p>'
     .'</div>'
     .'<div id="'.esc_attr($uid).'-range-wrap" style="filter:blur(8px);transition:filter 0.5s ease;user-select:none;">'
     .'<p id="'.esc_attr($uid).'-sidebar-range" class="imp-sr-'.esc_attr($uid).'" style="font-family:\'Cormorant Garamond\',serif;font-weight:700;font-size:1.5rem;line-height:1;color:hsl(var(--foreground));display:none;">—</p>'
     .'<p id="'.esc_attr($uid).'-sidebar-range-suffix" class="imp-sr-sfx-'.esc_attr($uid).'" style="font-family:Inter,sans-serif;font-size:.72rem;color:hsl(var(--muted-foreground));margin-top:.25rem;display:none;"></p>'
     .'<p id="'.esc_attr($uid).'-sidebar-range-placeholder" style="font-family:Inter,sans-serif;font-size:.8rem;color:hsl(var(--muted-foreground)/.5);">Answer the questions to see your range</p>'
     .'</div>'
     .'<div style="margin-top:.75rem;">'
     .'<div style="background:hsl(var(--secondary));border-radius:9999px;height:.25rem;overflow:hidden;">'
     .'<div id="'.esc_attr($uid).'-range-bar" class="imp-rb-'.esc_attr($uid).'" style="background:hsl(var(--primary)/.6);border-radius:9999px;height:100%;width:5%;transition:width .6s ease;"></div>'
     .'</div>'
     .'<p style="margin-top:.5rem;font-family:Inter,sans-serif;font-size:.72rem;color:hsl(var(--muted-foreground));">Range becomes more precise as you answer</p>'
     .'</div></div></div>';
}

add_shortcode( 'implant_estimator_ghl', 'cfg_implant_shortcode' );

function cfg_implant_shortcode() {
    $s           = cfg_get();
    $accent      = sanitize_hex_color( $s['imp_accent_color'] ?? '#1e3a5f' ) ?: '#1e3a5f';
    $cr          = absint( $s['card_radius']  ) . 'px';
    $ir          = absint( $s['input_radius'] ) . 'px';
    $br          = absint( $s['btn_radius']   ) . 'px';
    $uid         = 'imp' . wp_rand( 1000, 9999 );
    $nonce       = wp_create_nonce( 'cfg_implant_submit' );
    $ajax_url    = esc_url( admin_url( 'admin-ajax.php' ) );
    $surl        = esc_js( $s['imp_success_url'] ?? '' );
    $honeypot    = $s['spam_honeypot'] === '1';
    $show_arch   = $s['imp_show_full_arch'] === '1';
    $show_fin    = $s['imp_show_financing'] === '1';
    $currency    = $s['imp_currency'] ?? '$';
    $primary_hsl      = cfg_imp_hex_to_hsl( $accent );
    $pfg_hsl          = '0 0% 100%';
    $hide_header      = $s['imp_hide_header']    === '1';
    $show_price       = $s['imp_show_price']    !== '0';
    $show_insurance   = $s['imp_show_insurance'] !== '0';
    $no_price_title   = $s['imp_no_price_title']    ?? 'Your Estimate Is Ready';
    $no_price_sub     = $s['imp_no_price_subtitle'] ?? 'Book a free consultation and our team will walk you through your personalised treatment options and costs.';
    $no_price_btn     = $s['imp_no_price_btn']      ?? 'Book My Free Consultation';
    $offer_enabled    = $s['imp_offer_enabled']   === '1';
    $offer_badge      = $s['imp_offer_badge']     ?? 'Limited Time Offer';
    $offer_heading    = $s['imp_offer_heading']   ?? 'Claim Your Free Consultation';
    $offer_subtext    = $s['imp_offer_subtext']   ?? '';
    $offer_bullets    = array_filter( array_map( 'trim', explode( "\n", $s['imp_offer_bullets'] ?? '' ) ) );
    $offer_claim_btn  = $s['imp_offer_claim_btn'] ?? 'Claim My Free Offer';
    $offer_skip_btn   = $s['imp_offer_skip_btn']  ?? 'Skip for Now';
    $offer_ghl_key    = sanitize_key( $s['imp_offer_ghl_key'] ?? 'consultation_offer' ) ?: 'consultation_offer';
    $imp_price_clean = function($val, $default) { return (int)preg_replace('/[^0-9]/', '', (string)($val ?? $default)); };
    $prices_json = wp_json_encode([
        'single_min' => $imp_price_clean($s['imp_single_min'] ?? null, 3000),
        'single_max' => $imp_price_clean($s['imp_single_max'] ?? null, 6000),
        'multi_min'  => $imp_price_clean($s['imp_multi_min']  ?? null, 5000),
        'multi_max'  => $imp_price_clean($s['imp_multi_max']  ?? null, 20000),
        'arch_min'   => $imp_price_clean($s['imp_arch_min']   ?? null, 24000),
        'arch_max'   => $imp_price_clean($s['imp_arch_max']   ?? null, 30000),
        'graft_min'  => $imp_price_clean($s['imp_graft_min']  ?? null, 650),
        'graft_max'  => $imp_price_clean($s['imp_graft_max']  ?? null, 1100),
    ]);

    // Option button helper — fixed internal $val for logic, $label for display
    $opt = function( $key, $val, $label, $next, $sub = '' ) use ( $uid ) {
        $sub_html = $sub
            ? '<span style="display:block;margin-top:.125rem;font-family:Inter,sans-serif;color:hsl(var(--muted-foreground)/.7);font-size:.75rem;">' . esc_html($sub) . '</span>'
            : '';
        return '<button class="option-btn" style="background:hsl(var(--card));padding:1.1rem 1.5rem;border:2px solid hsl(var(--border));border-radius:var(--br);width:100%;text-align:left;cursor:pointer;"'
             . ' onclick="' . esc_attr($uid) . 'Sel(this,\'' . esc_js($key) . '\',\'' . esc_js($val) . '\',\'' . esc_js($label) . '\',\'' . esc_js($next) . '\')">'
             . '<span style="font-family:Inter,sans-serif;font-weight:600;color:hsl(var(--foreground));font-size:.875rem;">' . esc_html($label) . '</span>'
             . $sub_html . '</button>';
    };

    $back_btn = '<button onclick="' . esc_attr($uid) . 'Back()" style="display:inline-flex;align-items:center;gap:.375rem;margin-bottom:1.5rem;font-family:Inter,sans-serif;font-size:.875rem;color:hsl(var(--muted-foreground));background:none;border:none;cursor:pointer;padding:0;">'
              . '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg> Go back</button>';

    $sidebar = cfg_imp_sidebar( $uid );

    $qpanel = function( $id, $q, $sub, $opts_html ) use ( $uid, $back_btn, $sidebar ) {
        return '<div class="die-panel" id="' . esc_attr($uid) . '-panel-' . esc_attr($id) . '">'
             . '<main style="display:flex;flex-direction:column;flex:1;">'
             . '<div style="flex:1;margin:0 auto;padding:2rem 1.5rem;width:100%;max-width:64rem;box-sizing:border-box;">'
             . $back_btn
             . '<div class="imp-q-row" style="display:flex;flex-direction:column;gap:1.5rem;">'
             . '<div style="flex:1;min-width:0;">'
             . '<div class="die-question-card" style="background:hsl(var(--card));border:1px solid hsl(var(--border));border-radius:var(--cr);padding:2rem 2rem 2.5rem;box-shadow:0 1px 3px rgba(0,0,0,.06);position:relative;">'
             . '<h2 style="font-family:\'Cormorant Garamond\',serif;font-weight:600;color:hsl(var(--foreground));font-size:clamp(1.5rem,3vw,2rem);line-height:1.3;margin:0 0 .625rem;">' . esc_html($q) . '</h2>'
             . '<p style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.875rem;margin:0 0 2rem;">' . esc_html($sub) . '</p>'
             . '<div style="display:flex;flex-direction:column;gap:.75rem;">' . $opts_html . '</div>'
             . '</div></div>'
             . $sidebar
             . '</div></div></main></div>';
    };

    ob_start();
?><style>
@import url('https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&family=Inter:wght@300;400;500;600&display=swap');
<?php if($hide_header): ?>
header,#header,.header,#site-header,.site-header,#masthead,.masthead,
.navbar,.nav-bar,.navigation,nav.main-nav,#main-nav,.main-navigation,
#page-header,.page-header,.header-wrapper,.site-header-wrapper,
.header-container,.top-header{display:none!important;}
<?php endif; ?>
#<?= $uid ?>-app{--background:40 20% 97%;--foreground:200 10% 20%;--card:0 0% 100%;--card-foreground:200 10% 20%;--primary:<?= esc_attr($primary_hsl) ?>;--primary-foreground:<?= esc_attr($pfg_hsl) ?>;--secondary:40 18% 93%;--muted:40 12% 94%;--muted-foreground:200 8% 46%;--accent:100 10% 90%;--accent-foreground:100 14% 38%;--border:40 14% 88%;--br:<?= $br ?>;--cr:<?= $cr ?>;--ir:<?= $ir ?>;font-family:Inter,sans-serif;background-color:hsl(var(--background));color:hsl(var(--foreground));line-height:1.5;-webkit-font-smoothing:antialiased;margin:0 auto;}
#<?= $uid ?>-app *,#<?= $uid ?>-app *::before,#<?= $uid ?>-app *::after{box-sizing:border-box;border-width:0;border-style:solid;border-color:hsl(var(--border));}
#<?= $uid ?>-app h1,#<?= $uid ?>-app h2,#<?= $uid ?>-app h3,#<?= $uid ?>-app h4{font-size:inherit;font-weight:inherit;margin:0;}
#<?= $uid ?>-app p{margin:0;}
#<?= $uid ?>-app ul{list-style:none;margin:0;padding:0;}
#<?= $uid ?>-app button{font-family:inherit;font-size:100%;font-weight:inherit;line-height:inherit;color:inherit;margin:0;padding:0;background:transparent;-webkit-appearance:button;cursor:pointer;border:none;}
#<?= $uid ?>-app input{font-family:inherit;font-size:100%;font-weight:inherit;color:inherit;margin:0;padding:0;}
#<?= $uid ?>-app svg{display:block;vertical-align:middle;}
#<?= $uid ?>-app a{color:inherit;text-decoration:inherit;}
/* Panel system */
#<?= $uid ?>-app .die-panel{display:none;flex-direction:column;min-height:100vh;}
#<?= $uid ?>-app .die-panel.die-panel-active{display:flex;animation:<?= $uid ?>_panelIn 0.35s ease forwards;}
@keyframes <?= $uid ?>_panelIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
/* Option buttons */
#<?= $uid ?>-app .option-btn{transition:border-color .2s,background .2s,box-shadow .2s;}
#<?= $uid ?>-app .option-btn.selected{border-color:hsl(var(--primary))!important;background-color:hsl(var(--accent)/.6)!important;}
#<?= $uid ?>-app .option-btn:hover:not(.selected){border-color:hsl(var(--primary)/.5);background:hsl(var(--accent)/.6);box-shadow:0 2px 8px rgba(0,0,0,.06);}
/* CTA button */
#<?= $uid ?>-app .imp-cta-btn{display:inline-flex;align-items:center;gap:.625rem;padding:1.1rem 2.75rem;background:hsl(var(--primary));color:hsl(var(--primary-foreground));border-radius:<?= $br ?>;font-family:Inter,sans-serif;font-size:1rem;font-weight:500;letter-spacing:.02em;border:none;cursor:pointer;transition:background .2s,box-shadow .2s,transform .15s;box-shadow:0 2px 8px hsl(var(--primary)/.25);}
#<?= $uid ?>-app .imp-cta-btn:hover{background:hsl(var(--primary)/.85);box-shadow:0 6px 20px hsl(var(--primary)/.35);transform:translateY(-1px);}
#<?= $uid ?>-app .imp-cta-btn:active{transform:translateY(0);box-shadow:0 2px 8px hsl(var(--primary)/.25);}
#<?= $uid ?>-app .imp-cta-btn-outline{display:inline-flex;align-items:center;gap:.625rem;padding:1.1rem 2.25rem;background:transparent;color:hsl(var(--foreground));border-radius:<?= $br ?>;font-family:Inter,sans-serif;font-size:1rem;font-weight:500;letter-spacing:.02em;border:1.5px solid hsl(var(--border));cursor:pointer;transition:border-color .2s,background .2s,transform .15s;text-decoration:none;}
#<?= $uid ?>-app .imp-cta-btn-outline:hover{border-color:hsl(var(--primary)/.5);background:hsl(var(--accent)/.5);transform:translateY(-1px);}
#<?= $uid ?>-app .imp-cta-btn-outline:active{transform:translateY(0);}
/* Spinner */
@keyframes <?= $uid ?>_spin{to{transform:rotate(360deg)}}
#<?= $uid ?>-app .die-spinner{animation:<?= $uid ?>_spin 1s linear infinite;transform-origin:center;}
/* Pulse */
@keyframes <?= $uid ?>_pulse{0%,100%{opacity:1}50%{opacity:.3}}
#<?= $uid ?>-app .die-pulse-dot{display:inline-block;width:.5rem;height:.5rem;border-radius:9999px;background:hsl(var(--primary));animation:<?= $uid ?>_pulse 2s cubic-bezier(.4,0,.6,1) infinite;}
/* Sidebar blur */
#<?= $uid ?>-app .imp-range-blurred{filter:blur(8px);transition:filter .6s ease;user-select:none;-webkit-user-select:none;}
/* Inputs */
#<?= $uid ?>-app .imp-input{width:100%;padding:.875rem 1rem;border:1px solid hsl(var(--border));border-radius:var(--ir);font-size:.875rem;outline:none;transition:border-color .2s,box-shadow .2s;background:hsl(var(--card));color:hsl(var(--foreground));}
#<?= $uid ?>-app .imp-input:focus{border-color:hsl(var(--primary));box-shadow:0 0 0 3px hsl(var(--primary)/.12);}
/* Field error state */
#<?= $uid ?>-app .cfg-field-error .imp-input,#<?= $uid ?>-app .cfg-field-error .iti{border-color:#dc2626!important;box-shadow:0 0 0 3px rgba(220,38,38,.12)!important;}
#<?= $uid ?>-app .cfg-field-error .iti input[type=tel]{border-color:#dc2626!important;}
#<?= $uid ?>-app .cfg-field-msg{display:block;margin-top:.35rem;font-size:.72rem;color:#dc2626;font-weight:600;line-height:1.4;}
@keyframes <?= $uid ?>_shake{0%,100%{transform:translateX(0);}25%{transform:translateX(-6px);}50%{transform:translateX(6px);}75%{transform:translateX(-3px);}}
#<?= $uid ?>-app .cfg-shake{animation:<?= $uid ?>_shake .35s ease;}
/* Text question type */
#<?= $uid ?>-app .die-text-q-wrap{display:flex;flex-direction:column;gap:12px;padding:4px 0;}
#<?= $uid ?>-app .die-text-input{width:100%;padding:12px 16px;border:1px solid hsl(var(--border));border-radius:var(--ir);font-size:1rem;font-family:inherit;box-sizing:border-box;}
#<?= $uid ?>-app .die-next-btn{align-self:flex-start;padding:12px 28px;background:hsl(var(--primary));color:#fff;border:none;border-radius:var(--br);font-size:0.9rem;font-weight:600;cursor:pointer;}
#<?= $uid ?>-app .die-next-btn:hover{opacity:.9;}
/* Reveal button */
#<?= $uid ?>-reveal-btn:not(:disabled){cursor:pointer;opacity:1!important;}
#<?= $uid ?>-reveal-btn:not(:disabled):hover{<?= $s['btn_hover_bg_color'] ? 'background:' . esc_attr( $s['btn_hover_bg_color'] ) . '!important;' . ( $s['btn_hover_text_color'] ? 'color:' . esc_attr( $s['btn_hover_text_color'] ) . '!important;' : '' ) : 'background:hsl(var(--primary)/.85)!important;box-shadow:0 6px 20px hsl(var(--primary)/.3)!important;' ?>}
/* Intro layout */
#<?= $uid ?>-intro-cols{display:flex;flex-direction:column;gap:2.5rem;width:100%;}
#<?= $uid ?>-intro-left{flex:1;min-width:0;display:flex;flex-direction:column;justify-content:center;}
#<?= $uid ?>-intro-card{width:100%;flex-shrink:0;}
/* Question row */
#<?= $uid ?>-app .imp-q-row{display:flex;flex-direction:column;gap:1.5rem;}
/* Sidebar */
#<?= $uid ?>-sidebar{display:none;flex-direction:column;gap:1rem;width:100%;flex-shrink:0;}
/* Responsive */
@media(min-width:640px){
  #<?= $uid ?>-app .sm-flex-row{flex-direction:row!important;}
}
@media(min-width:1024px){
  #<?= $uid ?>-intro-cols{flex-direction:row;align-items:center;}
  #<?= $uid ?>-intro-card{width:22rem;}
  #<?= $uid ?>-app .imp-q-row{flex-direction:row!important;}
  #<?= $uid ?>-sidebar{width:18rem!important;}
}
</style>

<div id="<?= $uid ?>-app">

<!-- STEP PROGRESS BAR -->
<div style="position:sticky;top:0;z-index:50;background:hsl(var(--background)/.96);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);border-bottom:1px solid hsl(var(--border));padding:.625rem 1rem;">
  <div style="max-width:64rem;margin:0 auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.3rem;">
      <span id="<?= $uid ?>-step-label" style="font-family:Inter,sans-serif;font-weight:500;color:hsl(var(--muted-foreground));font-size:.75rem;letter-spacing:.025em;">Get Started</span>
      <span style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground)/.5);font-size:.75rem;">Free &middot; No Obligation</span>
    </div>
    <div style="background:hsl(var(--secondary));border-radius:9999px;width:100%;overflow:hidden;height:.3rem;">
      <div id="<?= $uid ?>-step-progress" style="background:hsl(var(--primary));border-radius:9999px;height:100%;width:5%;transition:width 0.55s cubic-bezier(0.4,0,0.2,1);"></div>
    </div>
  </div>
</div>

<div id="<?= $uid ?>-panels">

<!-- INTRO -->
<div class="die-panel" id="<?= $uid ?>-panel-intro">
  <main style="display:flex;flex-direction:column;flex:1;min-height:calc(100vh - 53px);">
    <div style="flex:1;margin:0 auto;padding:2.5rem 1.5rem;width:100%;max-width:64rem;display:flex;align-items:center;box-sizing:border-box;">
      <div id="<?= $uid ?>-intro-cols">
        <div id="<?= $uid ?>-intro-left">
          <div style="display:inline-flex;align-items:center;gap:.5rem;background:hsl(var(--accent)/.6);padding:.375rem 1rem;border:1px solid hsl(var(--border));border-radius:9999px;font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.75rem;align-self:flex-start;margin-bottom:1.5rem;">
            <span class="die-pulse-dot"></span>
            <?= esc_html( $s['imp_intro_title'] ) ?>
          </div>
          <h1 style="font-family:'Cormorant Garamond',serif;font-weight:600;color:hsl(var(--foreground));font-size:clamp(2rem,4vw,3rem);line-height:1.15;margin:0 0 1rem;">
            <?= nl2br( esc_html( $s['imp_intro_heading'] ) ) ?>
          </h1>
          <p style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:1rem;line-height:1.65;margin:0 0 1.25rem;max-width:26rem;">
            <?= nl2br( esc_html( $s['imp_intro_subtitle'] ) ) ?>
          </p>
          <?php
          $intro_bullets = array_filter( array_map( 'trim', explode( "\n", $s['imp_intro_bullets'] ?? '' ) ) );
          if ( ! empty( $intro_bullets ) ) : ?>
          <ul style="list-style:none;padding:0;margin:0 0 1.75rem;display:flex;flex-direction:column;gap:.5rem;">
            <?php foreach ( $intro_bullets as $b ) : ?>
            <li style="display:flex;align-items:center;gap:.5rem;font-family:Inter,sans-serif;font-size:.9rem;color:hsl(var(--muted-foreground));">
              <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="stroke:hsl(var(--primary));flex-shrink:0;"><polyline points="20 6 9 13 4 10"/></svg>
              <?= esc_html( $b ) ?>
            </li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
          <div>
            <?php if ( ! empty( $s['imp_intro_btn_url'] ) ): ?>
            <a href="<?= esc_url( $s['imp_intro_btn_url'] ) ?>" class="imp-cta-btn" style="text-decoration:none;display:inline-flex;align-items:center;gap:.5rem;">
              <?= esc_html( $s['imp_intro_btn'] ) ?>
              <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
            </a>
            <?php else: ?>
            <button onclick="<?= $uid ?>Nav('router')" class="imp-cta-btn">
              <?= esc_html( $s['imp_intro_btn'] ) ?>
              <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
            </button>
            <?php endif; ?>
            <?php if ( ( $s['imp_intro_micro_show'] ?? '0' ) === '1' && ! empty( $s['imp_intro_micro_text'] ) ): ?>
              <div style="margin-top:.6rem;font-size:.82rem;color:<?= esc_attr( $s['muted_color'] ) ?>;line-height:1.5;"><?= esc_html( $s['imp_intro_micro_text'] ) ?></div>
            <?php endif; ?>
            <?php if ( ( $s['imp_intro_trust_show'] ?? '0' ) === '1' && ! empty( $s['imp_intro_trust_text'] ) ): ?>
              <div style="margin-top:1.1rem;padding-top:1rem;border-top:1px solid <?= esc_attr( $s['border_color'] ) ?>;font-size:.85rem;color:<?= esc_attr( $s['muted_color'] ) ?>;font-weight:600;letter-spacing:.01em;"><?= esc_html( $s['imp_intro_trust_text'] ) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <div id="<?= $uid ?>-intro-card" style="display:none;"></div>
      </div>
    </div>
  </main>
</div>

<?php
// ── insurance next helper ──
$ins_next = $show_insurance ? 'ins' : 'summary';
?>

<?php
// ── Decode path configs ──
$single_qs        = json_decode( $s['imp_single_qs'],   true ) ?: [];
$multi_qs         = json_decode( $s['imp_multi_qs'],    true ) ?: [];
$arch_qs          = json_decode( $s['imp_arch_qs'],     true ) ?: [];
$ins_q            = json_decode( $s['imp_ins_q'],       true ) ?: null;
$router_opts_data = json_decode( $s['imp_router_opts'], true ) ?: [];

// ── Runtime: ensure 'not-removed' option exists (fallback if DB not yet migrated) ──
foreach ( $single_qs as &$_q ) {
    if ( ( $_q['field'] ?? '' ) === 'timeMissing' && ! in_array( 'not-removed', array_column( $_q['opts'] ?? [], 'val' ), true ) ) {
        array_unshift( $_q['opts'], [ 'val' => 'not-removed', 'label' => "Tooth hasn't been removed yet", 'sub' => '' ] );
        break;
    }
}
unset( $_q );
foreach ( $multi_qs as &$_q ) {
    if ( ( $_q['field'] ?? '' ) === 'timeMissingMult' && ! in_array( 'not-removed', array_column( $_q['opts'] ?? [], 'val' ), true ) ) {
        array_unshift( $_q['opts'], [ 'val' => 'not-removed', 'label' => "Teeth haven't been removed yet", 'sub' => '' ] );
        break;
    }
}
unset( $_q );

// ── Router ──
$router_html = '';
foreach ( $router_opts_data as $ro ) {
    $route_path = $ro['val']; // 'single','multiple','fullarch'
    if ( $route_path === 'fullarch' && ! $show_arch ) continue;
    // find the first question id of that path
    $path_qs   = $route_path === 'multiple' ? $multi_qs : ( $route_path === 'fullarch' ? $arch_qs : $single_qs );
    $first_id  = ! empty( $path_qs ) ? $path_qs[0]['id'] : 'summary';
    $router_html .= $opt( 'router', $ro['val'], $ro['label'], $first_id, $ro['sub'] ?? '' );
}
echo $qpanel( 'router', $s['imp_router_title'], $s['imp_router_sub'], $router_html );

// ── Render a path ──
$render_path = function( $qs, $path_end_next ) use ( $opt, $qpanel, $uid ) {
    foreach ( $qs as $i => $q ) {
        $next     = isset( $qs[ $i + 1 ] ) ? $qs[ $i + 1 ]['id'] : $path_end_next;
        $type     = $q['type'] ?? 'radio';
        $sub      = $q['subtitle'] ?? '';
        $required = $q['required'] ?? true;
        $skip_btn = $required ? '' :
            '<div style="text-align:center;margin-top:.875rem;">'
            . '<button type="button" style="background:none;border:none;cursor:pointer;font-family:Inter,sans-serif;font-size:.8125rem;color:hsl(var(--muted-foreground));text-decoration:underline;text-underline-offset:2px;padding:.25rem .5rem;"'
            . ' onclick="' . esc_attr($uid) . 'Nav(\'' . esc_js($next) . '\')">'
            . 'Skip this question</button></div>';
        if ( $type === 'radio' || $type === 'dropdown' ) {
            $opts_html = '';
            foreach ( $q['opts'] ?? [] as $o ) {
                $opts_html .= $opt( $q['field'], $o['val'], $o['label'], $next, $o['sub'] ?? '' );
            }
            echo $qpanel( $q['id'], $q['title'], $sub, $opts_html . $skip_btn );
        } elseif ( $type === 'text' || $type === 'textarea' ) {
            echo $qpanel( $q['id'], $q['title'], $sub,
                '<div class="die-text-q-wrap">'
                . ( $type === 'textarea'
                    ? '<textarea id="' . esc_attr($q['id']) . '-txt" rows="3" class="die-text-input" aria-label="' . esc_attr($q['title']) . '" onchange="window[uid+\'Sel\'](this,\'' . esc_js($q['field']) . '\',this.value,this.value,\'' . esc_js($next) . '\')"></textarea>'
                    : '<input type="text" id="' . esc_attr($q['id']) . '-txt" class="die-text-input" aria-label="' . esc_attr($q['title']) . '" placeholder="Type your answer..." />'
                  )
                . ( $type === 'text'
                    ? '<button class="die-next-btn" onclick="var el=document.getElementById(\'' . esc_attr($q['id']) . '-txt\');window[uid+\'Sel\'](this,\'' . esc_js($q['field']) . '\',el.value,el.value,\'' . esc_js($next) . '\')">Continue &#x2192;</button>'
                    : '<button class="die-next-btn" onclick="var el=document.getElementById(\'' . esc_attr($q['id']) . '-txt\');window[uid+\'Sel\'](this,\'' . esc_js($q['field']) . '\',el.value,el.value,\'' . esc_js($next) . '\')">Continue &#x2192;</button>'
                  )
                . '</div>'
                . $skip_btn
            );
        }
    }
};

// ── Single-tooth path ──
$render_path( $single_qs, $ins_next );

// ── Multiple-teeth path ──
$render_path( $multi_qs, $ins_next );

// ── Full-arch path ──
$render_path( $arch_qs, 'summary' );

// ── Insurance ──
if ( $show_insurance && $ins_q ) {
    $ins_required  = $ins_q['required'] ?? true;
    $ins_skip      = $ins_required ? '' :
        '<div style="text-align:center;margin-top:.875rem;">'
        . '<button type="button" style="background:none;border:none;cursor:pointer;font-family:Inter,sans-serif;font-size:.8125rem;color:hsl(var(--muted-foreground));text-decoration:underline;text-underline-offset:2px;padding:.25rem .5rem;"'
        . ' onclick="' . esc_attr($uid) . 'Nav(\'summary\')">'
        . 'Skip this question</button></div>';
    $ins_opts_html = '';
    foreach ( $ins_q['opts'] ?? [] as $o ) {
        $ins_opts_html .= $opt( $ins_q['field'], $o['val'], $o['label'], 'summary', $o['sub'] ?? '' );
    }
    echo $qpanel( $ins_q['id'], $ins_q['title'], $ins_q['subtitle'] ?? '', $ins_opts_html . $ins_skip );
}
?>

<!-- SUMMARY -->
<div class="die-panel" id="<?= $uid ?>-panel-summary">
  <main style="display:flex;flex-direction:column;flex:1;">
    <div style="flex:1;margin:0 auto;padding:1.5rem 1rem;width:100%;max-width:64rem;box-sizing:border-box;">
      <?= $back_btn ?>
      <div class="imp-q-row" style="display:flex;flex-direction:column;gap:1.5rem;">
        <div style="flex:1;min-width:0;">
          <div style="background:hsl(var(--card));border:1px solid hsl(var(--border));border-radius:var(--cr);padding:1.25rem 1.5rem 1.5rem;box-shadow:0 1px 3px rgba(0,0,0,.06);">
            <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.5rem;">
              <div style="width:2.75rem;height:2.75rem;border-radius:9999px;background:hsl(var(--primary)/.12);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
              </div>
              <h2 style="font-family:'Cormorant Garamond',serif;font-weight:600;color:hsl(var(--foreground));font-size:1.5rem;line-height:1.3;">Your estimate is almost ready</h2>
            </div>
            <p style="font-family:Inter,sans-serif;font-weight:500;color:hsl(var(--foreground));font-size:.875rem;margin:0 0 .75rem;">What we factored in</p>
            <div id="<?= $uid ?>-summary-list" style="display:flex;flex-direction:column;gap:.625rem;margin-bottom:1.25rem;"></div>
            <p id="<?= $uid ?>-summary-desc" style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.875rem;padding:1rem;background:hsl(var(--accent)/.4);border-radius:.75rem;margin-bottom:1.5rem;"></p>
            <button onclick="<?= $uid ?>Nav('<?= $offer_enabled ? 'offer' : 'lead' ?>')" style="display:inline-flex;justify-content:center;align-items:center;gap:.5rem;background:hsl(var(--primary));color:hsl(var(--primary-foreground));padding:1rem 2rem;border-radius:var(--br);width:100%;font-family:Inter,sans-serif;font-weight:500;font-size:1rem;letter-spacing:.025em;cursor:pointer;transition:box-shadow .2s;border:none;">
              Continue to My Estimate
              <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
            </button>
            <div style="margin-top:1rem;text-align:center;">
              <button onclick="<?= $uid ?>Back()" style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.875rem;background:none;border:none;cursor:pointer;text-decoration:underline;text-underline-offset:2px;">Go back</button>
            </div>
          </div>
        </div>
        <?= $sidebar ?>
      </div>
    </div>
  </main>
</div>

<?php if ( $offer_enabled ): ?>
<!-- CONSULTATION OFFER -->
<div class="die-panel" id="<?= $uid ?>-panel-offer">
  <main style="display:flex;flex-direction:column;flex:1;">
    <div style="flex:1;margin:0 auto;padding:1.5rem 1rem;width:100%;max-width:64rem;box-sizing:border-box;">
      <?= $back_btn ?>
      <div class="imp-q-row" style="display:flex;flex-direction:column;gap:1.5rem;">
        <div style="flex:1;min-width:0;">
          <div style="background:hsl(var(--card));border:1px solid hsl(var(--border));border-radius:var(--cr);padding:1.5rem 1.75rem 2rem;box-shadow:0 1px 3px rgba(0,0,0,.06);">
            <?php if ( $offer_badge ): ?>
            <div style="display:inline-flex;align-items:center;gap:.375rem;background:hsl(var(--primary)/.1);border:1px solid hsl(var(--primary)/.2);border-radius:9999px;padding:.375rem 1rem;font-family:Inter,sans-serif;font-size:.75rem;font-weight:600;color:hsl(var(--primary));text-transform:uppercase;letter-spacing:.06em;margin-bottom:1.25rem;">
              <i class="fa-solid fa-gift" style="font-size:.7rem;"></i> <?= esc_html($offer_badge) ?>
            </div>
            <?php endif; ?>
            <h2 style="font-family:'Cormorant Garamond',serif;font-weight:600;font-size:clamp(1.5rem,4vw,2rem);line-height:1.2;color:hsl(var(--foreground));margin:0 0 .625rem;"><?= esc_html($offer_heading) ?></h2>
            <?php if ( $offer_subtext ): ?>
            <p style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.9rem;line-height:1.6;margin:0 0 1.5rem;"><?= esc_html($offer_subtext) ?></p>
            <?php endif; ?>
            <?php if ( $offer_bullets ): ?>
            <div style="background:hsl(var(--accent)/.4);border:1px solid hsl(var(--border));border-radius:.75rem;padding:1.25rem 1.5rem;margin-bottom:1.75rem;">
              <div style="display:flex;flex-direction:column;gap:.875rem;">
                <?php foreach ( $offer_bullets as $b ): ?>
                <div style="display:flex;align-items:center;gap:.875rem;">
                  <div style="flex-shrink:0;width:1.5rem;height:1.5rem;background:hsl(var(--primary)/.12);border-radius:50%;display:flex;align-items:center;justify-content:center;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));"><polyline points="20 6 9 17 4 12"/></svg>
                  </div>
                  <span style="font-family:Inter,sans-serif;font-size:.9375rem;color:hsl(var(--foreground));"><?= esc_html($b) ?></span>
                </div>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>
            <div style="display:flex;flex-direction:column;gap:.875rem;">
              <button onclick="window['<?= esc_js($uid) ?>OfferChoice']('claimed')" class="imp-cta-btn" style="width:100%;justify-content:center;">
                <?= esc_html($offer_claim_btn) ?>
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
              </button>
              <button onclick="window['<?= esc_js($uid) ?>OfferChoice']('skipped')" class="imp-cta-btn-outline" style="width:100%;justify-content:center;">
                <?= esc_html($offer_skip_btn) ?>
              </button>
            </div>
          </div>
        </div>
        <?= $sidebar ?>
      </div>
    </div>
  </main>
</div>
<?php endif; ?>

<!-- LEAD CAPTURE -->
<div class="die-panel" id="<?= $uid ?>-panel-lead">
  <main style="display:flex;flex-direction:column;flex:1;">
    <div style="flex:1;margin:0 auto;padding:1.5rem 1rem;width:100%;max-width:64rem;box-sizing:border-box;">
      <?= $back_btn ?>
      <div class="imp-q-row" style="display:flex;flex-direction:column;gap:1.5rem;">
        <div style="flex:1;min-width:0;">
          <div style="background:hsl(var(--card));border:1px solid hsl(var(--border));border-radius:var(--cr);padding:1.25rem 1.5rem 1.5rem;box-shadow:0 1px 3px rgba(0,0,0,.06);">
            <div style="margin-bottom:1.5rem;">
              <?php if ( ( $s['imp_contact_progress_show'] ?? '0' ) === '1' && ! empty( $s['imp_contact_progress_text'] ) ): ?>
                <div style="display:inline-flex;align-items:center;gap:.4rem;margin-bottom:.625rem;padding:.3rem .75rem;background:hsl(var(--primary)/.1);color:hsl(var(--primary));border-radius:9999px;font-family:Inter,sans-serif;font-weight:600;font-size:.7rem;letter-spacing:.06em;text-transform:uppercase;">
                  <?= esc_html( $s['imp_contact_progress_text'] ) ?>
                </div>
              <?php endif; ?>
              <h2 style="font-family:'Cormorant Garamond',serif;font-weight:600;color:hsl(var(--foreground));font-size:1.5rem;line-height:1.3;margin:0 0 .5rem;"><?= esc_html( $s['imp_contact_title'] ) ?></h2>
              <p style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.875rem;"><?= esc_html( $s['imp_contact_subtitle'] ) ?></p>
            </div>
            <?php if ( $honeypot ): ?>
            <div style="position:absolute;left:-9999px;top:-9999px;overflow:hidden;" aria-hidden="true">
              <input type="text" name="imp_hp" id="<?= $uid ?>-hp" tabindex="-1" autocomplete="off"/>
            </div>
            <?php endif; ?>
            <form id="<?= $uid ?>-lead-form" style="display:flex;flex-direction:column;gap:1rem;">
              <div style="display:flex;gap:1rem;" class="sm-flex-row">
                <div style="flex:1;">
                  <label for="<?= $uid ?>-firstName" style="display:block;margin-bottom:.375rem;font-family:Inter,sans-serif;font-weight:500;color:hsl(var(--foreground));font-size:.875rem;">First Name <span style="color:hsl(var(--primary));">*</span></label>
                  <input type="text" id="<?= $uid ?>-firstName" class="imp-input" placeholder="First name" autocomplete="given-name" required>
                </div>
                <div style="flex:1;">
                  <label for="<?= $uid ?>-lastName" style="display:block;margin-bottom:.375rem;font-family:Inter,sans-serif;font-weight:500;color:hsl(var(--foreground));font-size:.875rem;">Last Name <span style="color:hsl(var(--primary));">*</span></label>
                  <input type="text" id="<?= $uid ?>-lastName" class="imp-input" placeholder="Last name" autocomplete="family-name" required>
                </div>
              </div>
              <div>
                <label for="<?= $uid ?>-email" style="display:block;margin-bottom:.375rem;font-family:Inter,sans-serif;font-weight:500;color:hsl(var(--foreground));font-size:.875rem;">Email Address <span style="color:hsl(var(--primary));">*</span></label>
                <input type="email" id="<?= $uid ?>-email" class="imp-input" placeholder="your@email.com" autocomplete="email" required>
              </div>
              <div>
                <label for="<?= $uid ?>-phone" style="display:block;margin-bottom:.375rem;font-family:Inter,sans-serif;font-weight:500;color:hsl(var(--foreground));font-size:.875rem;">Phone Number <span style="color:hsl(var(--primary));">*</span></label>
                <input type="tel" id="<?= $uid ?>-phone" class="imp-input" placeholder="Phone number" autocomplete="tel" required>
              </div>
              <button type="submit" id="<?= $uid ?>-reveal-btn" disabled
                style="display:inline-flex;justify-content:center;align-items:center;gap:.5rem;background:hsl(var(--primary));color:hsl(var(--primary-foreground));padding:1rem 2rem;border-radius:var(--br);width:100%;font-family:Inter,sans-serif;font-weight:500;font-size:1rem;letter-spacing:.025em;border:none;cursor:not-allowed;opacity:.6;margin-top:4px;transition:box-shadow .2s;">
                <?= esc_html( $s['imp_contact_btn'] ) ?>
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
              </button>
            </form>
            <?php if ( $s['imp_contact_btn2_enabled'] === '1' && ! empty( $s['imp_contact_btn2_url'] ) ): ?>
            <div style="text-align:center;margin-top:1rem;">
              <a href="<?= esc_url( $s['imp_contact_btn2_url'] ) ?>"
                 style="display:inline-flex;align-items:center;gap:.5rem;padding:.75rem 1.75rem;background:transparent;color:hsl(var(--foreground));border:1.5px solid hsl(var(--border));border-radius:var(--br);font-family:Inter,sans-serif;font-size:.9rem;font-weight:500;text-decoration:none;transition:border-color .2s,background .2s;">
                <?= esc_html( $s['imp_contact_btn2_label'] ) ?>
              </a>
            </div>
            <?php endif; ?>
            <?php if ( ( $s['imp_contact_consent_show'] ?? '0' ) === '1' && ! empty( $s['imp_contact_consent_text'] ) ): ?>
              <div style="margin-top:.875rem;padding:.7rem .9rem;background:hsl(var(--muted)/.25);border:1px solid hsl(var(--border));border-radius:var(--br);font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.75rem;line-height:1.55;"><?= nl2br( esc_html( $s['imp_contact_consent_text'] ) ) ?></div>
            <?php else: ?>
              <p style="margin-top:1rem;font-family:Inter,sans-serif;color:hsl(var(--muted-foreground)/.5);font-size:.75rem;text-align:center;">Your information is kept private and never sold.</p>
            <?php endif; ?>
            <?php if ( ( $s['imp_contact_trust_show'] ?? '0' ) === '1' && ( ! empty( $s['imp_contact_trust_text'] ) || ! empty( $s['imp_contact_trust_quote'] ) ) ): ?>
              <div style="margin-top:1rem;padding-top:.9rem;border-top:1px solid hsl(var(--border));text-align:center;font-family:Inter,sans-serif;">
                <?php if ( ! empty( $s['imp_contact_trust_text'] ) ): ?>
                  <div style="font-size:.85rem;color:hsl(var(--foreground));font-weight:600;letter-spacing:.01em;"><?= esc_html( $s['imp_contact_trust_text'] ) ?></div>
                <?php endif; ?>
                <?php if ( ! empty( $s['imp_contact_trust_quote'] ) ): ?>
                  <div style="margin-top:.4rem;font-size:.78rem;color:hsl(var(--muted-foreground));font-style:italic;line-height:1.55;"><?= esc_html( $s['imp_contact_trust_quote'] ) ?></div>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
        <?= $sidebar ?>
      </div>
    </div>
  </main>
</div>

<?php
// ── Helper: check-item row ──
$rci = function( $label ) {
    return '<div style="display:flex;align-items:center;gap:.5rem;">'
         . '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));flex-shrink:0;"><polyline points="20 6 9 13 4 10"/></svg>'
         . '<span style="font-family:Inter,sans-serif;color:hsl(var(--foreground));font-size:.875rem;">' . esc_html($label) . '</span>'
         . '</div>';
};

// ── Configurable includes per flow ──
$single_includes_raw = json_decode( $s['imp_single_includes']  ?? '[]', true ) ?: [];
$arch_includes_raw   = json_decode( $s['imp_fullarch_includes'] ?? '[]', true ) ?: [];
$single_includes_html = '';
foreach ( $single_includes_raw as $inc ) {
    if ( ! empty( $inc['enabled'] ) ) $single_includes_html .= $rci( $inc['label'] );
}
$arch_includes_html = '';
foreach ( $arch_includes_raw as $inc ) {
    if ( ! empty( $inc['enabled'] ) ) $arch_includes_html .= $rci( $inc['label'] );
}

// ── Bone graft note (text varies by display mode) ──
$graft_display = $s['imp_graft_display'] ?? 'addon';
$g_min = esc_html($currency) . esc_html( number_format( (int)($s['imp_graft_min'] ?? 650) ) );
$g_max = esc_html($currency) . esc_html( number_format( (int)($s['imp_graft_max'] ?? 1100) ) );
if ( $graft_display === 'included' ) {
    $graft_note_inner = '';
} elseif ( $graft_display === 'mention' ) {
    $graft_note_inner = '<strong>Bone grafting may be required.</strong> If so, an additional fee of approximately <strong>' . $g_min . ' &ndash; ' . $g_max . ' per area</strong> may apply &mdash; confirmed after your clinical exam.';
} else {
    $graft_note_inner = '<strong>Bone grafting, if required, is a separate additional procedure.</strong> Estimated cost: <strong>' . $g_min . ' &ndash; ' . $g_max . ' per area</strong>. Whether it is needed is confirmed after your clinical exam.';
}

// ── Extraction fee note (only when enabled; shown by JS when the answers indicate a removal) ──
$extract_enabled = ( $s['imp_extract_enabled'] ?? '0' ) === '1';
$_ext_fmt = function( $k, $d ) use ( $s, $currency ) {
    return esc_html( $currency ) . esc_html( number_format( (int) preg_replace( '/[^0-9]/', '', (string) ( $s[ $k ] ?? $d ) ) ) );
};
$extract_note_single = $extract_enabled
    ? '<strong>Extractions are not included in the implant fee.</strong> If a tooth needs to be removed, extraction is typically <strong>' . $_ext_fmt( 'imp_extract_single_min', '100' ) . ' &ndash; ' . $_ext_fmt( 'imp_extract_single_max', '300' ) . ' per tooth</strong>, confirmed after your clinical exam.'
    : '';
$extract_note_arch = $extract_enabled
    ? '<strong>Extractions are not included in the full-arch fee.</strong> If teeth need to be removed, extraction is typically <strong>' . $_ext_fmt( 'imp_extract_arch_min', '100' ) . ' &ndash; ' . $_ext_fmt( 'imp_extract_arch_max', '300' ) . ' per tooth</strong>, confirmed after your clinical exam.'
    : '';

// ── Result info sections (3 info boxes below price card) ──
$result_sections      = json_decode( $s['imp_result_sections'] ?? '[]', true ) ?: [];
$result_sections_html = '';
foreach ( $result_sections as $sec ) {
    $result_sections_html .= '<div style="background:hsl(var(--card));border:1px solid hsl(var(--border));border-radius:var(--cr);padding:1.25rem 1.5rem;box-shadow:0 1px 3px rgba(0,0,0,.06);margin-bottom:1rem;">';
    $result_sections_html .= '<p style="font-family:Inter,sans-serif;font-weight:600;color:hsl(var(--foreground));font-size:.9375rem;margin-bottom:.875rem;display:flex;align-items:center;gap:.5rem;"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><circle cx="12" cy="16" r=".5" fill="currentColor"/></svg>' . esc_html( $sec['title'] ) . '</p>';
    $result_sections_html .= '<div style="display:flex;flex-direction:column;gap:.5rem;">';
    foreach ( ( $sec['items'] ?? [] ) as $item ) {
        $result_sections_html .= '<div style="display:flex;align-items:flex-start;gap:.5rem;"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--muted-foreground)/.5);flex-shrink:0;margin-top:2px;"><circle cx="12" cy="12" r="10"/></svg><span style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.875rem;line-height:1.5;">' . esc_html( $item ) . '</span></div>';
    }
    $result_sections_html .= '</div></div>';
}

// ── CTA buttons (dual: Book + optional Call) ──
$cal_svg = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>';
$ph_svg  = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.56 1h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 8.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
$show_book = ( $s['imp_cta_book_enabled'] ?? '1' ) === '1';
$show_call = ( $s['imp_cta_call_enabled'] ?? '0' ) === '1' && ! empty( $s['imp_cta_phone'] );
$phone_clean = esc_attr( preg_replace('/[^0-9+\-\(\)\s]/', '', $s['imp_cta_phone'] ?? '' ) );
$cta_buttons = '';
if ( $show_book || $show_call ) {
    $cta_buttons = '<div style="display:flex;gap:.75rem;flex-wrap:wrap;justify-content:center;padding-top:1.25rem;">';
    if ( $show_book ) {
        $cta_buttons .= '<button type="button" class="imp-cta-btn" onclick="window[\'' . esc_js( $uid ) . 'BookCTA\']()">' . $cal_svg . ' ' . esc_html( $s['imp_cta_book_label'] ) . '</button>';
    }
    if ( $show_call ) {
        $cta_buttons .= '<a href="tel:' . $phone_clean . '" class="imp-cta-btn-outline">' . $ph_svg . ' ' . esc_html( $s['imp_cta_call_label'] ) . '</a>';
    }
    $cta_buttons .= '</div>';
}

$fin_block = ( $show_fin && ! empty( $s['imp_financing_text'] ) )
    ? '<div style="display:flex;align-items:flex-start;gap:.75rem;background:hsl(var(--accent)/.4);padding:1rem 1.25rem;border:1px solid hsl(var(--border));border-radius:.75rem;margin-bottom:1rem;">'
      . '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));flex-shrink:0;margin-top:1px;"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>'
      . '<p style="font-family:Inter,sans-serif;color:hsl(var(--foreground)/.8);font-size:.875rem;">' . esc_html( $s['imp_financing_text'] ) . '</p>'
      . '</div>'
    : '';
$disc_block = ! empty( $s['imp_disclaimer'] )
    ? '<div style="margin-bottom:1.5rem;text-align:center;"><p style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground)/.7);font-size:.75rem;line-height:1.65;">' . esc_html( $s['imp_disclaimer'] ) . '</p></div>'
    : '';
$no_price_card = '<div style="background:hsl(var(--card));border:1px solid hsl(var(--border));border-radius:var(--cr);padding:2.5rem 2rem;box-shadow:0 1px 3px rgba(0,0,0,.06);text-align:center;margin-bottom:1.5rem;">'
    . '<div style="width:3.5rem;height:3.5rem;border-radius:9999px;background:hsl(var(--primary)/.1);display:flex;align-items:center;justify-content:center;margin:0 auto 1.25rem;"><svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>'
    . '<h2 style="font-family:\'Cormorant Garamond\',serif;font-weight:600;color:hsl(var(--foreground));font-size:clamp(1.5rem,4vw,2rem);line-height:1.25;margin:0 0 1rem;">' . esc_html($no_price_title) . '</h2>'
    . '<p style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.9375rem;line-height:1.65;margin:0 auto 2rem;max-width:26rem;">' . esc_html($no_price_sub) . '</p>'
    . ( $no_price_btn
        ? '<button type="button" class="imp-cta-btn" style="margin:0 auto;" onclick="window[\'' . esc_js($uid) . 'BookCTA\']()">' . esc_html($no_price_btn) . '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></button>'
        : ''
      )
    . '</div>';
?>

<?php
$_badge = function($txt) use ($uid) {
    return '<div style="display:flex;justify-content:center;margin-bottom:1.5rem;"><div style="display:inline-flex;align-items:center;gap:.375rem;background:hsl(var(--accent)/.6);padding:.375rem 1rem;border:1px solid hsl(var(--border));border-radius:9999px;font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.75rem;"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>' . esc_html($txt) . '</div></div>';
};
?>

<?php
// Shared left-column price card builder
$_price_col = function( $range_id, $label_id, $subtitle, $includes_html, $graft_id, $extra_inner = '', $includes_label = 'Included in your estimate' ) use ( $uid, $s, $graft_note_inner, $fin_block, $disc_block, $cta_buttons, $extract_note_single, $extract_note_arch ) {
    $extract_note = strpos( $graft_id, 'fullarch' ) !== false ? $extract_note_arch : $extract_note_single;
    $extract_id   = str_replace( 'graft-note', 'extract-note', $graft_id );
    ob_start(); ?>
    <div style="flex:1;min-width:0;">
      <div style="background:hsl(var(--card));border:1px solid hsl(var(--border));border-radius:var(--cr);padding:2rem 2rem 2rem;box-shadow:0 1px 3px rgba(0,0,0,.06);text-align:center;margin-bottom:1rem;">
        <p id="<?= $label_id ?>" style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.8125rem;font-weight:500;margin-bottom:.5rem;"><?= esc_html( $s['imp_result_title'] ) ?></p>
        <p id="<?= $range_id ?>" style="font-family:'Cormorant Garamond',serif;font-weight:700;color:hsl(var(--foreground));font-size:clamp(2rem,8vw,3.25rem);line-height:1;margin-bottom:.375rem;">Calculating&hellip;</p>
        <p id="<?= $subtitle ?>" style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground)/.7);font-size:.875rem;margin-bottom:<?= $includes_html ? '1.5rem' : '.5rem' ?>;"><?= esc_html( $s['imp_result_subtitle'] ) ?></p>
        <?php if ( $includes_html ): ?>
        <div style="display:flex;flex-direction:column;gap:.5rem;max-width:20rem;margin:0 auto;text-align:left;">
          <p style="font-family:Inter,sans-serif;font-weight:600;color:hsl(var(--foreground));font-size:.8125rem;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.25rem;"><?= esc_html($includes_label) ?></p>
          <?= $includes_html ?>
        </div>
        <?php endif; ?>
        <?= $extra_inner ?>
        <?php if ( $extract_note ): ?>
        <div id="<?= $extract_id ?>" style="display:none;background:hsl(var(--accent)/.5);padding:.875rem 1rem;border:1px solid hsl(var(--border));border-radius:.75rem;text-align:left;margin-top:1.25rem;">
          <p style="font-family:Inter,sans-serif;color:hsl(var(--foreground)/.8);font-size:.875rem;line-height:1.6;"><?= $extract_note ?></p>
        </div>
        <?php endif; ?>
        <?php if ( $graft_note_inner ): ?>
        <div id="<?= $graft_id ?>" style="display:none;background:hsl(var(--accent)/.5);padding:.875rem 1rem;border:1px solid hsl(var(--border));border-radius:.75rem;text-align:left;margin-top:1.25rem;">
          <p style="font-family:Inter,sans-serif;color:hsl(var(--foreground)/.8);font-size:.875rem;line-height:1.6;"><?= $graft_note_inner ?></p>
        </div>
        <?php endif; ?>
      </div>
      <?= $fin_block ?>
      <?= $disc_block ?>
      <?= $cta_buttons ?>
    </div>
    <?php return ob_get_clean();
};

// Shared right-column sections (only when sections exist)
$_sections_col = $result_sections_html
    ? '<div style="width:100%;max-width:22rem;flex-shrink:0;">' . $result_sections_html . '</div>'
    : '';
?>

<!-- RESULT: SINGLE -->
<div class="die-panel" id="<?= $uid ?>-panel-result-single">
  <main style="display:flex;flex-direction:column;flex:1;">
    <div style="flex:1;margin:0 auto;padding:1.5rem 1rem 2rem;width:100%;max-width:64rem;box-sizing:border-box;">
      <?= $_badge('Your Estimate Is Ready') ?>
      <?php if ( $show_price ): ?>
      <div class="imp-q-row" style="display:flex;flex-direction:column;gap:1.5rem;align-items:flex-start;">
        <?= $_price_col(
            $uid.'-result-single-range',
            $uid.'-result-single-label',
            $uid.'-result-single-subtitle',
            $single_includes_html,
            $uid.'-graft-note-single'
        ) ?>
        <?= $_sections_col ?>
      </div>
      <?php else: ?>
      <?= $no_price_card ?>
      <?= $disc_block ?>
      <?php endif; ?>
    </div>
  </main>
</div>

<!-- RESULT: MULTIPLE -->
<div class="die-panel" id="<?= $uid ?>-panel-result-multiple">
  <main style="display:flex;flex-direction:column;flex:1;">
    <div style="flex:1;margin:0 auto;padding:1.5rem 1rem 2rem;width:100%;max-width:64rem;box-sizing:border-box;">
      <?= $_badge('Your Estimate Is Ready') ?>
      <?php if ( $show_price ): ?>
      <div class="imp-q-row" style="display:flex;flex-direction:column;gap:1.5rem;align-items:flex-start;">
        <?= $_price_col(
            $uid.'-result-multiple-range',
            $uid.'-result-multiple-label',
            $uid.'-result-multiple-count',
            $single_includes_html,
            $uid.'-graft-note-multiple',
            '<div id="'.$uid.'-multi-tier-note" style="display:none;background:hsl(var(--accent)/.4);border:1px solid hsl(var(--border));border-radius:.75rem;padding:.875rem 1rem;text-align:left;margin-bottom:1rem;margin-top:.75rem;"><p id="'.$uid.'-multi-tier-text" style="font-family:Inter,sans-serif;font-size:.825rem;color:hsl(var(--foreground)/.75);line-height:1.6;margin:0;"></p></div>',
            'Included per implant'
        ) ?>
        <?= $_sections_col ?>
      </div>
      <?php else: ?>
      <?= $no_price_card ?>
      <?= $disc_block ?>
      <?php endif; ?>
    </div>
  </main>
</div>

<!-- RESULT: FULL ARCH -->
<div class="die-panel" id="<?= $uid ?>-panel-result-fullarch">
  <main style="display:flex;flex-direction:column;flex:1;">
    <div style="flex:1;margin:0 auto;padding:1.5rem 1rem 2rem;width:100%;max-width:64rem;box-sizing:border-box;">
      <?= $_badge('Your Estimate Is Ready') ?>
      <?php if ( $show_price ): ?>
      <div class="imp-q-row" style="display:flex;flex-direction:column;gap:1.5rem;align-items:flex-start;">
        <?= $_price_col(
            $uid.'-result-fullarch-range',
            $uid.'-result-fullarch-label',
            $uid.'-result-fullarch-suffix',
            $arch_includes_html,
            $uid.'-graft-note-fullarch'
        ) ?>
        <?= $_sections_col ?>
      </div>
      <?php else: ?>
      <?= $no_price_card ?>
      <?= $disc_block ?>
      <?php endif; ?>
    </div>
  </main>
</div>

</div><!-- /panels -->
</div><!-- /app -->

<script>
(function(){
  'use strict';
  var uid    = '<?= esc_js($uid) ?>';
  var config = {
    ajaxUrl:  '<?= esc_js( admin_url('admin-ajax.php') ) ?>',
    nonce:    '<?= esc_js($nonce) ?>',
    currency: '<?= esc_js($currency) ?>',
    prices:   <?= $prices_json ?>,
    honeypot: <?= $honeypot ? 'true' : 'false' ?>,
    showIns:  <?= $show_insurance ? 'true' : 'false' ?>,
    result_suffix_single:   '<?= esc_js( $s['imp_result_single_suffix'] ) ?>',
    result_suffix_multiple: '<?= esc_js( $s['imp_result_multiple_suffix'] ) ?>',
    result_suffix_fullarch: '<?= esc_js( $s['imp_result_fullarch_suffix'] ) ?>',
    resultCtaUrl:       '<?= esc_js( ! empty( $s['imp_cta_book_url'] ) ? $s['imp_cta_book_url'] : ( ! empty( $s['imp_success_url'] ) ? $s['imp_success_url'] : '' ) ) ?>',
    contactRedirectUrl: '<?= esc_js( $s['imp_contact_btn_url'] ?? '' ) ?>',
    graftDisplay: '<?= esc_js( $s['imp_graft_display'] ?? 'addon' ) ?>',
    singlePrice:      <?= ( ($s['imp_single_price'] ?? '0') === '1' ) ? 'true' : 'false' ?>,
    singlePriceValue: <?= (int) preg_replace('/[^0-9]/', '', (string)($s['imp_single_price_value'] ?? '5000')) ?>,
    offerEnabled: <?= $offer_enabled ? 'true' : 'false' ?>,
    offerGhlKey:  '<?= esc_js( $offer_ghl_key ) ?>'
  };

  /* ── STATE ── */
  var s = {
    flow: null,
    answers:     {},   // {fieldKey: val}
    answersL:    {},   // {fieldKey: label}
    offerChoice: ''    // 'claimed' | 'skipped' | ''
  };

  // ── Path configs injected by PHP ──
  var impPaths = <?php echo json_encode([
    'router'   => $router_opts_data,
    'single'   => $single_qs,
    'multiple' => $multi_qs,
    'fullarch' => $arch_qs,
    'ins'      => $show_insurance ? $ins_q : null,
  ], JSON_UNESCAPED_UNICODE); ?>;

  function getPathQs(flow) {
    return flow === 'multiple' ? impPaths.multiple : (flow === 'fullarch' ? impPaths.fullarch : impPaths.single);
  }
  function getGraftVal(flow) {
    var qs = getPathQs(flow);
    if (!qs) return '';
    for (var i=0; i<qs.length; i++) {
      if (qs[i].pricing_role === 'bone_graft') return s.answers[qs[i].field] || '';
    }
    return '';
  }

  var currentPanel = 'intro';
  var navHistory   = [];

  /* ── STEP MAP ── */
  function buildStepMap() {
    var map = { intro: {label:'Get Started', pct:5}, router: {label:'Step 1', pct:11} };
    ['single','multiple','fullarch'].forEach(function(flow) {
      var qs = getPathQs(flow);
      var hasIns = (flow !== 'fullarch') && <?php echo $show_insurance ? 'true' : 'false'; ?>;
      // total steps = 1 (router) + qs.length + (hasIns?1:0) + 1 (summary) + 1 (lead) + 1 (result)
      var total = qs.length + 4 + (hasIns ? 1 : 0);
      qs.forEach(function(q, i) {
        map[q.id] = {label:'Step '+(i+2)+' of '+total, pct: Math.round((i+2)/total*100)};
      });
      if (hasIns && impPaths.ins) {
        map['ins'] = {label:'Step '+(qs.length+2)+' of '+total, pct: Math.round((qs.length+2)/total*100)};
      }
    });
    return map;
  }
  var stepMap = buildStepMap();

  function getStepInfo(id) {
    if (stepMap[id]) return stepMap[id];
    var flow = s.flow || 'single';
    var qs = getPathQs(flow);
    var hasIns = (flow !== 'fullarch') && <?php echo $show_insurance ? 'true' : 'false'; ?>;
    var hasOffer = <?php echo $offer_enabled ? 'true' : 'false'; ?>;
    var total = qs.length + 4 + (hasIns ? 1 : 0) + (hasOffer ? 1 : 0);
    if (id === 'summary') return {label:'Step '+(total - (hasOffer ? 3 : 2))+' of '+total, pct:Math.round((total-(hasOffer?3:2))/total*100)};
    if (id === 'offer')   return {label:'Step '+(total-2)+' of '+total, pct:Math.round((total-2)/total*100)};
    if (id === 'lead')    return {label:'Step '+(total-1)+' of '+total, pct:Math.round((total-1)/total*100)};
    if (id.indexOf('result') === 0) return {label:'Step '+total+' of '+total, pct:100};
    return {label:'', pct:0};
  }

  var msgs = {
    router:           ['Starting your estimate\u2026',          'A few short questions'],
    a1:               ['Personalizing your estimate\u2026',     'Adjusting for your case'],
    a2:               ['Updating your estimate\u2026',          'Adjusting for tooth location'],
    a3:               ['Narrowing your range\u2026',            'Adjusting for timeline'],
    a4:               ['Almost there\u2026',                    'One more detail'],
    m1:               ['Starting your estimate\u2026',          'A few short questions'],
    m2:               ['Calculating your range\u2026',          'Based on tooth count'],
    m3:               ['Updating your estimate\u2026',          'Adjusting for location'],
    m4:               ['Narrowing your range\u2026',            'Adjusting for timeline'],
    m5:               ['Almost there\u2026',                    'One more detail'],
    b1:               ['Starting your full-arch estimate\u2026','A few short questions'],
    b2:               ['Updating your estimate\u2026',          'Adjusting for your arch'],
    b3:               ['Almost there\u2026',                    'One more detail'],
    ins:              ['Final detail\u2026',                     'Insurance information'],
    summary:          ['Reviewing your answers\u2026',           'Your estimate is being prepared'],
    lead:             ['Ready to reveal\u2026',                  'Just one more step'],
    'result-single':  ['Preparing your estimate\u2026',          'Finalizing your range'],
    'result-multiple':['Calculating your range\u2026',           'Based on your answers'],
    'result-fullarch':['Preparing your overview\u2026',          'Reviewing full-arch options']
  };

  /* ── HELPERS ── */
  // Build a clean range label: currency prefix appears ONCE at the start,
  // only the symbol ($/£/€/¥/₹) is repeated on the second value.
  // e.g. currency="CAD $" -> "CAD $20,000 – $40,000" (not "CAD $20,000 – CAD $40,000")
  function fmtRange(min, max) {
    var cur = config.currency || '$';
    if (config.singlePrice) {
      // Use the configured single price value (admin sets it explicitly in settings)
      var val = parseInt(config.singlePriceValue, 10);
      if (isNaN(val) || val <= 0) val = Math.round((min + max) / 2 / 100) * 100; // fallback to midpoint
      return cur + val.toLocaleString('en-US');
    }
    var symMatch = cur.match(/[$£€¥₹]/);
    var sym = symMatch ? symMatch[0] : '';
    return cur + min.toLocaleString('en-US') + ' \u2013 ' + sym + max.toLocaleString('en-US');
  }

  function getRange() {
    var p = config.prices;
    if (s.flow === 'fullarch') {
      var arch = s.answers['archSelection'] || '';
      var multi = arch === 'both' ? 2 : 1;
      var archSuffix = arch === 'both' ? 'for both arches' : arch === 'upper' ? 'upper arch' : arch === 'lower' ? 'lower arch' : config.result_suffix_fullarch;
      return {label: fmtRange(p.arch_min * multi, p.arch_max * multi), suffix: ' \u2014 '+archSuffix};
    }
    var graftVal = getGraftVal(s.flow);
    var addGraft = config.graftDisplay === 'included' && (graftVal === 'yes' || graftVal === 'not-sure');
    var bMin, bMax;
    if (s.flow === 'multiple') {
      var count = s.teethCountN;
      if (count === null || isNaN(count)) {
        // Unknown count — show the configured multiple range as-is
        bMin = p.multi_min;
        bMax = p.multi_max;
        if (addGraft) { bMin += p.graft_min; bMax += p.graft_max; }
        return {label: fmtRange(bMin, bMax), suffix: ' \u2014 multiple implants'};
      }
      bMin = p.single_min * count;
      bMax = p.single_max * count;
      // Cap at configured multiple max
      if (bMin > p.multi_max) bMin = p.multi_max;
      if (bMax > p.multi_max) bMax = p.multi_max;
      if (addGraft) { bMin += p.graft_min; bMax += p.graft_max; }
      return {label: fmtRange(bMin, bMax), suffix: ' \u2014 '+count+' implants'};
    }
    bMin = p.single_min; bMax = p.single_max;
    if (addGraft) { bMin += p.graft_min; bMax += p.graft_max; }
    return {label: fmtRange(bMin, bMax), suffix: ' \u2014 '+config.result_suffix_single};
  }

  /* ── SHOW PANEL ── */
  function showPanel(id) {
    document.querySelectorAll('#' + uid + '-app .die-panel').forEach(function(p){
      p.classList.remove('die-panel-active');
    });
    var el = document.getElementById(uid + '-panel-' + id);
    if (el) el.classList.add('die-panel-active');
    window.scrollTo(0, 0);
  }

  function updateStepBar(id) {
    var info = getStepInfo(id);
    var lel = document.getElementById(uid + '-step-label');
    var pel = document.getElementById(uid + '-step-progress');
    if (lel) lel.textContent = info.label;
    if (pel) pel.style.width = info.pct + '%';
  }

  /* ── SIDEBAR ── */
  function updateSidebar() {
    var tags = [];
    if (s.flow === 'single') {
      tags.push({l:'Replacing:', v:'One missing tooth'});
    } else if (s.flow === 'multiple') {
      tags.push({l:'Replacing:', v:'Several missing teeth'});
    } else if (s.flow === 'fullarch') {
      tags.push({l:'Replacing:', v:'Full arch / denture'});
    }
    var _fieldLabels = {
      toothLocation:   'Location:',    timeMissing:     'Missing for:',
      boneGraft:       'Bone graft:',  situationSingle: 'Situation:',
      teethCount:      'Teeth:',       teethLocation:   'Location:',
      timeMissingMult: 'Missing for:', boneGraftMult:   'Bone graft:',
      situationMult:   'Situation:',   archSelection:   'Arch:',
      situationArch:   'Situation:',   archDuration:    'Duration:'
    };
    var pathQs = getPathQs(s.flow) || [];
    for (var si = 0; si < pathQs.length; si++) {
      var sq = pathQs[si];
      var sv = s.answersL[sq.field];
      if (sv) tags.push({l: (sq.sidebar_label || _fieldLabels[sq.field] || sq.title.split(' ').slice(0,2).join(' ') + ':'), v: sv});
    }
    if (impPaths.ins) {
      var insV = s.answersL[impPaths.ins.field];
      if (insV) tags.push({l:'Insurance:', v:insV});
    }

    var html = tags.length
      ? tags.map(function(t){
          return '<div style="display:inline-flex;align-items:center;gap:.375rem;background:hsl(var(--accent));padding:.375rem .75rem;border:1px solid hsl(var(--border));border-radius:9999px;font-family:Inter,sans-serif;font-size:.75rem;">'
               + '<span style="color:hsl(var(--muted-foreground));">' + t.l + '</span>'
               + '<span style="font-weight:500;color:hsl(var(--foreground));">' + t.v + '</span>'
               + '</div>';
        }).join('')
      : '<p style="color:hsl(var(--muted-foreground)/.6);font-size:.8rem;font-family:Inter,sans-serif;">Select your answers to build your estimate</p>';

    document.querySelectorAll('.imp-st-' + uid).forEach(function(el){ el.innerHTML = html; });

    if (s.flow !== null) {
      var r   = getRange();
      var pqs = getPathQs(s.flow) || [];
      var maxA = pqs.length + 1 + (s.flow !== 'fullarch' && impPaths.ins ? 1 : 0);
      var pct = Math.max(5, Math.min(90, (tags.length / maxA) * 90));
      // Progressive blur — starts at 8px, clears as answers accumulate
      var blurPx = Math.max(0, Math.round(8 - (pct / 90) * 8));
      var rw = document.getElementById(uid + '-range-wrap');
      if (rw) { rw.style.filter = blurPx > 0 ? 'blur(' + blurPx + 'px)' : ''; rw.style.userSelect = blurPx > 0 ? 'none' : ''; }
      // Show live price range — hide placeholder, reveal range
      var placeholder = document.getElementById(uid + '-sidebar-range-placeholder');
      if (placeholder) placeholder.style.display = 'none';
      document.querySelectorAll('.imp-sr-' + uid).forEach(function(el){
        el.style.display = 'block';
        el.textContent = r.label;
      });
      document.querySelectorAll('.imp-sr-sfx-' + uid).forEach(function(el){
        el.style.display = 'block';
        el.textContent = r.suffix.replace(/^\s*—\s*/, '');
      });
      document.querySelectorAll('.imp-rb-' + uid).forEach(function(el){ el.style.width = pct + '%'; });
    }
  }

  /* ── NAVIGATE ── */
  function navigate(panelId) {
    navHistory.push(currentPanel);
    var m = msgs[panelId] || ['Loading\u2026', ''];
    var curEl  = document.getElementById(uid + '-panel-' + currentPanel);
    var cardEl = curEl ? curEl.querySelector('.die-question-card') : null;

    if (cardEl) {
      cardEl.style.position = 'relative';
      var ov = document.createElement('div');
      ov.id = uid + '-spinner-ov';
      ov.style.cssText = 'position:absolute;inset:0;border-radius:inherit;background:hsl(var(--card));display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:2rem;z-index:5;opacity:0;transition:opacity 0.2s ease;';
      ov.innerHTML = '<div style="margin-bottom:1.25rem;">'
        + '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="die-spinner" style="stroke:hsl(var(--primary));display:block;"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>'
        + '</div>'
        + '<p style="font-family:\'Cormorant Garamond\',serif;font-weight:600;color:hsl(var(--foreground));font-size:1.375rem;margin:0 0 .375rem;">' + m[0] + '</p>'
        + '<p style="font-family:Inter,sans-serif;color:hsl(var(--muted-foreground));font-size:.875rem;margin:0 0 1.25rem;">' + m[1] + '</p>'
        + '<div style="display:flex;gap:.375rem;align-items:center;justify-content:center;">'
        + '<div style="width:.375rem;height:.375rem;border-radius:9999px;background:hsl(var(--primary)/.4);animation:' + uid + '_pulse 1.2s ease-in-out infinite;"></div>'
        + '<div style="width:.375rem;height:.375rem;border-radius:9999px;background:hsl(var(--primary)/.4);animation:' + uid + '_pulse 1.2s ease-in-out .2s infinite;"></div>'
        + '<div style="width:.375rem;height:.375rem;border-radius:9999px;background:hsl(var(--primary)/.4);animation:' + uid + '_pulse 1.2s ease-in-out .4s infinite;"></div>'
        + '</div>';
      cardEl.appendChild(ov);
      requestAnimationFrame(function(){ ov.style.opacity = '1'; });
    }

    updateSidebar();

    setTimeout(function(){
      var old = document.getElementById(uid + '-spinner-ov');
      if (old) old.parentNode.removeChild(old);
      currentPanel = panelId;
      showPanel(panelId);
      updateStepBar(panelId);
      cfgTrImp('step', panelId);
      if (panelId === 'summary') buildSummary();
      if (panelId === 'result-single' || panelId === 'result-multiple' || panelId === 'result-fullarch') renderResult(panelId);
    }, 1700);
  }

  function goBack() {
    if (!navHistory.length) return;
    currentPanel = navHistory.pop();
    showPanel(currentPanel);
    updateStepBar(currentPanel);
    updateSidebar();
  }

  /* ── SELECT OPTION ── */
  function selectOpt(btn, key, val, label, next) {
    if (!_cfgImpStarted) {
      _cfgImpStarted=true;
      cfgTrImp('start','');
      var sb=document.getElementById(uid+'-sidebar'); if(sb){ sb.style.opacity='0'; sb.style.display='flex'; requestAnimationFrame(function(){ sb.style.transition='opacity .4s ease'; sb.style.opacity='1'; }); }
    }
    s.answers[key]  = val;
    s.answersL[key] = label;
    if (key === 'router') {
      s.flow = val; // 'single','multiple','fullarch'
    }
    // special: teethCount numeric for pricing
    if (key === 'teethCount') {
      var parsed = parseInt(val, 10);
      s.teethCountN = isNaN(parsed) ? null : parsed;
    }
    var par = btn.closest ? btn.closest('.die-options') : btn.parentNode;
    if (par) {
      var btns = par.querySelectorAll('.option-btn');
      for (var i = 0; i < btns.length; i++) btns[i].classList.remove('selected');
    }
    btn.classList.add('selected');
    navigate(next);
  }

  /* ── SUMMARY ── */
  function buildSummary() {
    var items = [];
    var ck = function(text) {
      return '<div style="display:flex;align-items:center;gap:.625rem;">'
           + '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="color:hsl(var(--primary));flex-shrink:0;"><polyline points="20 6 9 13 4 10"/></svg>'
           + '<span style="font-family:Inter,sans-serif;color:hsl(var(--foreground));font-size:.875rem;">' + text + '</span>'
           + '</div>';
    };
    var flowLabel = s.flow === 'multiple' ? 'multiple missing teeth'
                  : s.flow === 'fullarch' ? 'full arch / denture'
                  : 'one missing tooth';
    items.push(ck('Replacing: <strong>' + flowLabel + '</strong>'));

    var pathQs = getPathQs(s.flow) || [];
    for (var i = 0; i < pathQs.length; i++) {
      var q = pathQs[i];
      var ans = s.answersL[q.field];
      if (ans) {
        var qLabel = q.summary_label || q.title;
        items.push(ck(qLabel + ': <strong>' + ans + '</strong>'));
      }
    }
    if (impPaths.ins) {
      var insAns = s.answersL[impPaths.ins.field];
      if (insAns) items.push(ck('Insurance: <strong>' + insAns + '</strong>'));
    }
    var desc = s.flow === 'single'
      ? 'We\u2019ve prepared your likely treatment range based on a single missing tooth. Enter your details to unlock the full estimate.'
      : s.flow === 'multiple'
      ? 'We\u2019ve prepared your likely treatment range based on ' + (s.answersL['teethCount'] || 'multiple') + ' missing teeth. Enter your details to unlock the full estimate.'
      : 'We\u2019ve prepared your likely treatment range based on full-arch restoration. Enter your details to unlock the full estimate.';
    var listEl = document.getElementById(uid + '-summary-list');
    var descEl = document.getElementById(uid + '-summary-desc');
    if (listEl) listEl.innerHTML = items.join('');
    if (descEl) descEl.textContent = desc;
  }

  /* ── RENDER RESULT ── */
  function animateRange(elId, val) {
    var el = document.getElementById(elId);
    if (!el) return;
    el.style.opacity = '0'; el.style.transform = 'scale(0.92) translateY(10px)';
    setTimeout(function(){
      el.textContent = val;
      el.style.transition = 'opacity 0.7s ease, transform 0.7s cubic-bezier(0.16,1,0.3,1)';
      el.style.opacity = '1'; el.style.transform = 'scale(1) translateY(0)';
    }, 120);
  }

  var _n2w = {1:'Single',2:'Two',3:'Three',4:'Four',5:'Five',6:'Six',7:'Seven'};
  function renderResult(panelId) {
    // Fully unblur the sidebar price card on result screen
    var rw = document.getElementById(uid + '-range-wrap');
    if (rw) { rw.style.filter = ''; rw.style.userSelect = ''; }
    var r = getRange();
    var showGraft = config.graftDisplay !== 'included';
    // Extraction note: shown when any answer on this path signals a tooth still to be removed
    var _extVals = { single: ['not-removed','needs-removal'], multiple: ['not-removed','needs-removal'], fullarch: ['failing-teeth','beyond-repair'] };
    var _flowKey = panelId.replace('result-','');
    var _extEl = document.getElementById(uid + '-extract-note-' + _flowKey);
    if (_extEl) {
      var _need = false, _pq = getPathQs(_flowKey) || [];
      for (var _i = 0; _i < _pq.length; _i++) {
        if ((_extVals[_flowKey] || []).indexOf(s.answers[_pq[_i].field]) !== -1) { _need = true; break; }
      }
      _extEl.style.display = _need ? 'block' : 'none';
    }
    if (panelId === 'result-single') {
      animateRange(uid + '-result-single-range', r.label);
      var lbl = document.getElementById(uid + '-result-single-label');
      if (lbl) lbl.textContent = 'Single Tooth Implant Treatment';
      var gns = document.getElementById(uid + '-graft-note-single');
      var gv  = getGraftVal('single');
      if (gns) gns.style.display = (showGraft && (gv === 'yes' || gv === 'not-sure')) ? 'block' : 'none';
    } else if (panelId === 'result-multiple') {
      animateRange(uid + '-result-multiple-range', r.label);
      var count = s.teethCountN;
      var countKnown = count !== null && !isNaN(count);
      var word  = countKnown ? (_n2w[count] || count) : 'Multiple';
      var lbl2  = document.getElementById(uid + '-result-multiple-label');
      if (lbl2) lbl2.textContent = word + '-Tooth Implant Treatment';
      var cnt   = document.getElementById(uid + '-result-multiple-count');
      if (cnt)  cnt.textContent  = countKnown ? (count + ' implants \u00d7 single-implant rate') : 'Multiple implants \u2014 estimated range';
      var gvm   = getGraftVal('multiple');
      var gnm   = document.getElementById(uid + '-graft-note-multiple');
      if (gnm)  gnm.style.display = (showGraft && (gvm === 'yes' || gvm === 'not-sure')) ? 'block' : 'none';
      var tierNote = document.getElementById(uid + '-multi-tier-note');
      var tierText = document.getElementById(uid + '-multi-tier-text');
      if (tierNote && tierText) {
        if (count >= 5) {
          tierText.textContent = 'This estimate is based on ' + count + ' individual implants at the single-implant rate. For larger cases, a full-arch solution (All-on-4 / All-on-6) may offer better value \u2014 ask us about it at your consultation.';
          tierNote.style.display = 'block';
        } else {
          tierNote.style.display = 'none';
        }
      }
    } else if (panelId === 'result-fullarch') {
      animateRange(uid + '-result-fullarch-range', r.label);
      var arch      = s.answers['archSelection'] || '';
      var archWord  = arch === 'both' ? 'Full Arch (Upper & Lower) Treatment' : arch === 'upper' ? 'Upper Arch Implant Treatment' : arch === 'lower' ? 'Lower Arch Implant Treatment' : 'Full Arch Implant Treatment';
      var lbl3      = document.getElementById(uid + '-result-fullarch-label');
      if (lbl3) lbl3.textContent = archWord;
      var archPanelSfx = document.getElementById(uid + '-result-fullarch-suffix');
      if (archPanelSfx) archPanelSfx.textContent = r.suffix.replace(/^\s*\u2014\s*/, '');
    }
  }

  /* ── FORM VALIDATION ── */
  function checkValidity() {
    var fn  = document.getElementById(uid + '-firstName');
    var ln  = document.getElementById(uid + '-lastName');
    var em  = document.getElementById(uid + '-email');
    var ph  = document.getElementById(uid + '-phone');
    var btn = document.getElementById(uid + '-reveal-btn');
    if (!fn || !ln || !em || !ph || !btn) return;
    var ok = fn.value.trim().length > 0
          && ln.value.trim().length > 0
          && em.value.trim().indexOf('@') > 0
          && ph.value.trim().length > 0;
    btn.disabled      = !ok;
    btn.style.opacity = ok ? '1' : '0.6';
    btn.style.cursor  = ok ? 'pointer' : 'not-allowed';
  }

  /* ── FORM SUBMIT ── */
  var isSubmitting = false;

  // Per-field error helpers for the implant lead form
  function _impFieldWrap(el){ var p=el.parentNode; return (p && p.tagName==='DIV') ? p : el; }
  function _impMarkErr(el, msg){
    var w = _impFieldWrap(el); if (!w) return;
    w.classList.add('cfg-field-error');
    w.classList.remove('cfg-shake'); void w.offsetWidth; w.classList.add('cfg-shake');
    var m = w.querySelector('.cfg-field-msg');
    if (!m) { m = document.createElement('span'); m.className = 'cfg-field-msg'; w.appendChild(m); }
    m.textContent = msg;
  }
  function _impClearErr(el){
    var w = _impFieldWrap(el); if (!w) return;
    w.classList.remove('cfg-field-error');
    var m = w.querySelector('.cfg-field-msg'); if (m) m.remove();
  }
  function _impFieldLabel(el){
    var id = el.id;
    if (id) { var l = document.querySelector('label[for="'+id+'"]'); if (l) return l.textContent.trim().replace(/\s*\*\s*$/, ''); }
    return el.placeholder || 'This field';
  }
  // Auto-clear errors as user types in any lead-form field
  ['-firstName','-lastName','-email','-phone'].forEach(function(suffix){
    var el = document.getElementById(uid + suffix);
    if (!el) return;
    el.addEventListener('input',  function(){ _impClearErr(el); });
    el.addEventListener('change', function(){ _impClearErr(el); });
  });

  function handleSubmit(e) {
    e.preventDefault();
    if (isSubmitting) return;

    var fnEl = document.getElementById(uid + '-firstName');
    var lnEl = document.getElementById(uid + '-lastName');
    var emEl = document.getElementById(uid + '-email');
    var phEl = document.getElementById(uid + '-phone');

    var invalid = [];
    [['firstName',fnEl],['lastName',lnEl],['email',emEl],['phone',phEl]].forEach(function(pair){
      var el = pair[1]; if (!el) return;
      _impClearErr(el);
      if (!el.value.trim()) { _impMarkErr(el, _impFieldLabel(el) + ' is required.'); invalid.push(el); }
    });
    // Email format
    if (emEl && emEl.value.trim() && invalid.indexOf(emEl) === -1) {
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emEl.value.trim())) {
        _impMarkErr(emEl, 'Please enter a valid email address (e.g. you@example.com).');
        invalid.push(emEl);
      }
    }
    // Phone format (international)
    if (phEl && phEl.value.trim() && invalid.indexOf(phEl) === -1 && !window.cfgPhoneValid(phEl)) {
      _impMarkErr(phEl, 'Please enter a valid phone number.');
      invalid.push(phEl);
    }
    if (invalid.length) {
      try { invalid[0].focus({preventScroll:true}); invalid[0].scrollIntoView({behavior:'smooth',block:'center'}); } catch(e) {}
      return;
    }

    isSubmitting = true;
    var fn = fnEl.value.trim();
    var ln = lnEl.value.trim();
    var em = emEl.value.trim();
    var ph = phEl.value.trim();
    var phElL = phEl;
    <?php if($honeypot): ?>
    var hp = document.getElementById(uid + '-hp');
    if (hp && hp.value) { isSubmitting = false; return; }
    <?php endif; ?>
    var btn = document.getElementById(uid + '-reveal-btn');
    if (btn) { btn.disabled = true; btn.style.opacity = '0.6'; btn.style.cursor = 'not-allowed'; }

    // Submit to GHL then navigate to results
    var r     = getRange();
    var panel = 'result-' + (s.flow || 'single');
    var fd    = new FormData();
    fd.append('action',    'cfg_implant_submit');
    fd.append('cfg_landing', <?= cfg_landing_url_js( 'implant' ) ?>);
    fd.append('src', (function(){try{return sessionStorage.getItem('lead_src')||'';}catch(e){return '';}})());
    fd.append('imp_nonce', config.nonce);
    fd.append('firstName', fn);
    fd.append('lastName',  ln);
    fd.append('email',     em);
    fd.append('phone',     ph);
    <?php if($honeypot): ?>fd.append('imp_hp', '');<?php endif; ?>
    fd.append('flow', s.flow || '');
    var allQs = (getPathQs(s.flow) || []).concat(impPaths.ins ? [impPaths.ins] : []);
    for (var qi = 0; qi < allQs.length; qi++) {
      var qf = allQs[qi].field;
      fd.append('answer[' + qf + ']',  s.answers[qf]  || '');
      fd.append('answerL[' + qf + ']', s.answersL[qf] || '');
    }
    fd.append('range',     r.label + r.suffix);
    fd.append('rangeType', panel);
    if (config.offerEnabled && s.offerChoice) {
      fd.append('offer_choice',   s.offerChoice);
      fd.append('offer_ghl_key',  config.offerGhlKey);
    }
    var _up = new URLSearchParams(window.location.search);
    var _ss = {}; try{_ss=JSON.parse(sessionStorage.getItem('scad_tracking_params')||'{}');}catch(e){}
    function _gp(k){var v='';_up.forEach(function(val,key){if(key.toLowerCase()===k)v=val;});return v||_ss[k]||'';}
    ['utmcampaign_custom','utmmedium_custom','utmcontent_custom','utmkeyword_custom','utmterm_custom','gclid_custom'].forEach(function(k){ fd.append(k, _gp(k)); });
    function _nav() {
      if (config.contactRedirectUrl) {
        var url = config.contactRedirectUrl;
        ['utmcampaign_custom','utmmedium_custom','utmcontent_custom','utmkeyword_custom','utmterm_custom','gclid_custom'].forEach(function(k){
          var v = _gp(k); if (v) url += (url.indexOf('?') >= 0 ? '&' : '?') + k + '=' + encodeURIComponent(v);
        });
        window.location.href = url;
      } else {
        navigate(panel);
      }
    }
    <?= cfg_fresh_nonce_js() ?>
    window.cfgFreshNonce(config.ajaxUrl, 'cfg_implant_submit', config.nonce).then(function(n){ fd.set('imp_nonce', n); return fetch(config.ajaxUrl, { method:'POST', body:fd }); })
      .then(function(r){ return r.json(); })
      .then(function(d){
        isSubmitting = false;
        if (btn) { btn.disabled = false; btn.style.opacity = '1'; btn.style.cursor = 'pointer'; }
        if (d.success) cfgTrImp('complete',''); // only count as complete when server confirmed
        _nav();
      })
      .catch(function(){
        isSubmitting = false;
        if (btn) { btn.disabled = false; btn.style.opacity = '1'; btn.style.cursor = 'pointer'; }
        _nav(); // still navigate to result on network error, but don't count as complete
      });
  }

  /* ── RESULTS CTA — redirects to configured URL (with UTM params) ── */
  function handleCTABook() {
    if (!config.resultCtaUrl) return;
    var up  = new URLSearchParams(window.location.search);
    var _ss = {}; try{_ss=JSON.parse(sessionStorage.getItem('scad_tracking_params')||'{}');}catch(e){}
    function _gp(k){var v='';up.forEach(function(val,key){if(key.toLowerCase()===k)v=val;});return v||_ss[k]||'';}
    var url = config.resultCtaUrl;
    ['utmcampaign_custom','utmmedium_custom','utmcontent_custom','utmkeyword_custom','utmterm_custom','gclid_custom'].forEach(function(k){
      var v = _gp(k); if (v) url += (url.indexOf('?') >= 0 ? '&' : '?') + k + '=' + encodeURIComponent(v);
    });
    window.location.href = url;
  }

  /* ── Conversion tracking ── */
  var _cfgSidImp = sessionStorage.getItem('cfg_sid_implant') || (function(){ var id=Math.random().toString(36).slice(2)+Date.now().toString(36); sessionStorage.setItem('cfg_sid_implant',id); return id; })();
  function cfgTrImp(ev,sk){ var fd=new FormData(); fd.append('action','cfg_track'); fd.append('form_type','implant'); fd.append('event_type',ev); fd.append('step_key',sk||''); fd.append('session_id',_cfgSidImp); fd.append('page_id',<?= cfg_page_id_js() ?>); fd.append('page_url',location.href.split('#')[0]); fetch(config.ajaxUrl,{method:'POST',body:fd}).catch(function(){}); }
  var _cfgImpStarted=false;

  /* ── INIT ── */
  var initialized = false;
  function init() {
    if (initialized) return;
    initialized = true;
    if (!sessionStorage.getItem('cfg_v_implant')) { sessionStorage.setItem('cfg_v_implant','1'); cfgTrImp('view',''); }
    showPanel('intro');
    updateStepBar('intro');
    var form = document.getElementById(uid + '-lead-form');
    if (form) form.addEventListener('submit', handleSubmit);
    ['firstName','lastName','email','phone'].forEach(function(f){
      var el = document.getElementById(uid + '-' + f);
      if (el) el.addEventListener('input', checkValidity);
    });
  }

  window[uid + 'Nav']         = navigate;
  window[uid + 'Back']        = goBack;
  window[uid + 'Sel']         = selectOpt;
  window[uid + 'BookCTA']     = handleCTABook;
  window[uid + 'OfferChoice'] = function(choice) {
    s.offerChoice = choice;
    navigate('lead');
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else { init(); }
})();
</script>
<?php
    return ob_get_clean();
}


// ═══════════════════════════════════════════════════════════════
//  IMPLANT ESTIMATOR — AJAX SUBMIT
// ═══════════════════════════════════════════════════════════════
add_action( 'wp_ajax_cfg_implant_submit',        'cfg_implant_ajax_submit' );
add_action( 'wp_ajax_nopriv_cfg_implant_submit', 'cfg_implant_ajax_submit' );

function cfg_implant_ajax_submit() {
    if ( ! cfg_verify_public_nonce( $_POST['imp_nonce'] ?? '', 'cfg_implant_submit' ) ) {
        wp_send_json_error( 'Security check failed. Please refresh and try again.' );
    }

    $s = cfg_get();

    // Honeypot
    if ( $s['spam_honeypot'] === '1' && ! empty( $_POST['imp_hp'] ) ) {
        wp_send_json_error( 'Submission blocked.' );
    }

    // Sanitise
    $first = sanitize_text_field( $_POST['firstName'] ?? '' );
    $last  = sanitize_text_field( $_POST['lastName']  ?? '' );
    $phone = sanitize_text_field( $_POST['phone']     ?? '' );
    $email = sanitize_email(      $_POST['email']     ?? '' );

    if ( empty( $first ) ) wp_send_json_error( 'First name is required.' );
    if ( empty( $last ) )  wp_send_json_error( 'Last name is required.' );
    if ( empty( $phone ) ) wp_send_json_error( 'Phone number is required.' );
    if ( ! is_email( $email ) ) wp_send_json_error( 'A valid email address is required.' );

    if ( empty( $s['ghl_api_key'] ) || empty( $s['ghl_location_id'] ) ) {
        wp_send_json_error( 'Form is not fully configured. Please contact us directly.' );
    }

    // Decode path configs
    $single_qs = json_decode( $s['imp_single_qs'], true ) ?: [];
    $multi_qs  = json_decode( $s['imp_multi_qs'],  true ) ?: [];
    $arch_qs   = json_decode( $s['imp_arch_qs'],   true ) ?: [];
    $ins_q     = json_decode( $s['imp_ins_q'],     true ) ?: null;

    $flow = sanitize_text_field( $_POST['flow'] ?? '' );
    $range = sanitize_text_field( $_POST['range'] ?? '' );
    $range_type = sanitize_text_field( $_POST['rangeType'] ?? '' );

    // Build a clean range string for the GHL custom field: strip currency prefix
    // ("CAD $", "$", etc.) and suffix after em-dash (" — for both arches", " — 5 implants").
    // GHL field shows only the numeric price range, e.g. "3,000 – 6,000".
    $range_for_ghl = $range;
    $range_for_ghl = preg_replace( '/\x{2014}.*$/u', '', $range_for_ghl );   // drop em-dash suffix
    $range_for_ghl = preg_replace( '/[^\d,]+/u', ' ', $range_for_ghl );      // keep digits and commas only
    $range_for_ghl = trim( preg_replace( '/\s+/', ' ', $range_for_ghl ) );
    if ( preg_match( '/^([\d,]+)\s+([\d,]+)$/', $range_for_ghl, $m ) ) {
        $range_for_ghl = $m[1] . ' – ' . $m[2];
    } elseif ( $range_for_ghl === '' ) {
        $range_for_ghl = $range; // fallback if regex didn't match
    }

    $path_qs = $flow === 'multiple' ? $multi_qs : ( $flow === 'fullarch' ? $arch_qs : $single_qs );
    $all_qs  = $path_qs;
    if ( $ins_q ) $all_qs[] = $ins_q;

    // Tags
    $tags = [ 'implant-estimate' ];

    // Custom fields — dynamic
    $answers  = $_POST['answer']  ?? [];
    $custom   = [];
    $custom[] = [ 'key' => 'implant_flow',   'field_value' => $flow ];
    $custom[] = [ 'key' => 'implant_range',  'field_value' => $range_for_ghl ];
    $custom[] = [ 'key' => 'latest_form_date','field_value' => current_time( 'M j, Y g:i A' ) ];
    foreach ( $all_qs as $q ) {
        $raw_field = $q['field'] ?? '';
        $field     = sanitize_key( $raw_field );
        // POST key uses original case (camelCase); fall back to sanitized (lowercase) key
        $val = sanitize_text_field( $answers[ $raw_field ] ?? $answers[ $field ] ?? '' );
        if ( $field !== '' && $val !== '' ) {
            $custom[] = [ 'key' => 'implant_' . $field, 'field_value' => $val ];
        }
    }
    $offer_choice  = sanitize_text_field( $_POST['offer_choice']  ?? '' );
    $offer_ghl_key = sanitize_key( $_POST['offer_ghl_key'] ?? '' );
    if ( $offer_choice !== '' && $offer_ghl_key !== '' ) {
        $custom[] = [ 'key' => $offer_ghl_key, 'field_value' => $offer_choice ];
    }
    $_utm_map = [
        // GHL normalizes fieldKey to lowercase on create — even if the field was
        // originally created with mixed case. Push in lowercase to match what's stored.
        'utmcampaign_custom' => 'utmcampaign_custom',
        'utmmedium_custom'   => 'utmmedium_custom',
        'utmcontent_custom'  => 'utmcontent_custom',
        'utmkeyword_custom'  => 'utmkeyword_custom',
        'utmterm_custom'     => 'utmterm_custom',
        'gclid_custom'       => 'gclid_custom',
    ];
    foreach ( $_utm_map as $post_key => $ghl_key ) {
        $val = sanitize_text_field( $_POST[ $post_key ] ?? '' );
        if ( $val !== '' ) $custom[] = [ 'key' => $ghl_key, 'field_value' => $val ];
    }

    $payload = [
        'firstName'  => $first,
        'lastName'   => $last,
        'email'      => $email,
        'phone'      => $phone,
        'locationId' => $s['ghl_location_id'],
        'source'     => 'Implant Estimator Form',
        'tags'       => $tags,
    ];
    if ( $custom ) $payload['customFields'] = $custom;

    $response = wp_remote_post( 'https://services.leadconnectorhq.com/contacts/upsert', [
        'headers' => [
            'Authorization' => 'Bearer ' . $s['ghl_api_key'],
            'Content-Type'  => 'application/json',
            'Version'       => '2021-07-28',
        ],
        'body'    => wp_json_encode( $payload ),
        'timeout' => 15,
    ] );

    if ( is_wp_error( $response ) ) {
        wp_send_json_error( 'Could not reach the CRM. Please try again.' );
    }

    $code = wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    $ghl_ok = ( $code === 200 || $code === 201 );
    $entry_meta = array_filter( [
        'flow'         => $flow,
        'range'        => $range,
        'range_type'   => $range_type,
        'utm_campaign' => sanitize_text_field( $_POST['utmcampaign_custom'] ?? '' ),
        'utm_medium'   => sanitize_text_field( $_POST['utmmedium_custom']   ?? '' ),
        'utm_content'  => sanitize_text_field( $_POST['utmcontent_custom']  ?? '' ),
        'utm_keyword'  => sanitize_text_field( $_POST['utmkeyword_custom']  ?? '' ),
        'utm_term'     => sanitize_text_field( $_POST['utmterm_custom']     ?? '' ),
        'gclid'        => sanitize_text_field( $_POST['gclid_custom']       ?? '' ),
    ] );
    foreach ( $all_qs as $q ) {
        $raw_field = $q['field'] ?? '';
        $field     = sanitize_key( $raw_field );
        $val       = sanitize_text_field( $answers[ $raw_field ] ?? $answers[ $field ] ?? '' );
        if ( $field !== '' && $val !== '' ) $entry_meta[ $field ] = $val;
    }
    $cfg_landing_url = cfg_lead_landing_url();
    if ( $cfg_landing_url !== '' ) $entry_meta['landing'] = $cfg_landing_url;
    $entry_meta = array_merge( $entry_meta, cfg_lead_src() ); // this visit's traffic source wins
    $entry_meta['_ghl_fields_sent'] = $custom;
    $entry_meta['_ghl_http_code']   = $code;
    $entry_meta['_ghl_response']    = $body;
    error_log( '[CFG Implant] sent customFields: ' . wp_json_encode( $custom ) );
    error_log( '[CFG Implant] GHL HTTP ' . $code . ': ' . wp_json_encode( $body ) );
    cfg_log_entry( 'implant', $first, $last, $email, $phone, $entry_meta, $ghl_ok ? 'ok' : 'error' );

    if ( $ghl_ok ) {
        wp_send_json_success( 'Contact created.' );
    } else {
        $msg = $body['message'] ?? ( 'Unexpected error (HTTP ' . $code . ').' );
        wp_send_json_error( $msg );
    }
}

// ═══════════════════════════════════════════════════════════════
//  REVIEW FORM — SETTINGS & HELPERS
// ═══════════════════════════════════════════════════════════════
define( 'CFG_REVIEW_OPTION', 'cfg_review_settings' );

function cfg_review_defaults() {
    return [
        'clinic_name'      => '',
        'google_url'       => '',
        'facebook_url'     => '',
        'yelp_url'         => '',
        'treatments'       => "Dental Implants\nInvisalign\nTeeth Whitening\nVeneers\nDentures\nRoot Canal\nCrowns & Bridges\nBraces",
        'staff'            => '',
        'keywords'         => "gentle team\nno wait time\nclean and modern\neasy parking",
        'bad_thanks_msg'   => 'Thank you for sharing your feedback. A member of our team will be in touch with you shortly.',
        'ghl_sentiment'    => 'review_sentiment',
        'ghl_review'       => 'review_text',
        'ghl_treatments'   => 'review_treatments',
        'ghl_staff'        => 'review_staff',
        'ghl_feedback'     => 'review_feedback',
        'ghl_stars'        => 'review_stars',
        'page_top_padding'    => '7',
        'page_bottom_padding' => '7',
        'hide_page_header'    => '0',
    ];
}

function cfg_review_sanitize( $in ) {
    $out  = [];
    $strs = [ 'clinic_name', 'bad_thanks_msg', 'ghl_sentiment', 'ghl_review', 'ghl_treatments', 'ghl_staff', 'ghl_feedback', 'ghl_stars', 'page_top_padding', 'page_bottom_padding' ];
    foreach ( $strs as $k ) $out[ $k ] = sanitize_text_field( $in[ $k ] ?? '' );
    $urls = [ 'google_url', 'facebook_url', 'yelp_url' ];
    foreach ( $urls as $k ) $out[ $k ] = esc_url_raw( $in[ $k ] ?? '' );
    foreach ( [ 'treatments', 'staff', 'keywords' ] as $k ) $out[ $k ] = sanitize_textarea_field( $in[ $k ] ?? '' );
    $out['hide_page_header'] = ! empty( $in['hide_page_header'] ) ? '1' : '0';
    return $out;
}

function cfg_review_get() {
    return (array) get_option( CFG_REVIEW_OPTION, [] ) + cfg_review_defaults();
}

add_action( 'admin_init', function () {
    register_setting( CFG_SLUG, CFG_REVIEW_OPTION, [ 'sanitize_callback' => 'cfg_review_sanitize' ] );
} );

// ═══════════════════════════════════════════════════════════════
//  REVIEW FORM — SHORTCODE [review_form_ghl]
// ═══════════════════════════════════════════════════════════════
add_shortcode( 'cfg_review_form', 'cfg_review_shortcode' );
add_shortcode( 'review_form_ghl', 'cfg_review_shortcode' );

function cfg_review_shortcode( $atts = [] ) {
    $rv   = cfg_review_get();
    $s    = cfg_get();
    $font = cfg_font_setup( $s );

    $pri = esc_attr( $s['primary_color'] );
    $bg  = esc_attr( $s['bg_color'] );
    $tc  = esc_attr( $s['text_color'] );
    $mc  = esc_attr( $s['muted_color'] );
    $bc  = esc_attr( $s['border_color'] );
    $bw  = esc_attr( $s['font_weight_bold'] );
    $nw  = esc_attr( $s['font_weight_normal'] );
    $cr  = absint( $s['card_radius'] )  . 'px';
    $ir  = absint( $s['input_radius'] ) . 'px';
    $br  = absint( $s['btn_radius']   ) . 'px';

    $card_shadow = $s['card_shadow'] === '1' ? 'box-shadow:0 4px 24px rgba(0,0,0,0.08);' : '';
    $card_border = $s['card_border'] === '1' ? "border:1px solid {$bc};" : '';

    $tp  = floatval( $rv['page_top_padding']    ?: 7 ) . 'rem';
    $bp  = floatval( $rv['page_bottom_padding'] ?: 7 ) . 'rem';
    $uid = 'rvf' . uniqid();
    $bad_msg = esc_html( $rv['bad_thanks_msg'] );

    $treats_arr = array_values( array_filter( array_map( 'trim', explode( "\n", $rv['treatments'] ) ) ) );
    $staff_arr  = array_values( array_filter( array_map( 'trim', explode( "\n", $rv['staff'] ) ) ) );
    $kw_arr     = array_values( array_filter( array_map( 'trim', explode( "\n", $rv['keywords'] ) ) ) );

    $treats_html = '';
    foreach ( $treats_arr as $t ) {
        $treats_html .= '<button type="button" class="rvf-bubble" data-val="' . esc_attr( $t ) . '">' . esc_html( $t ) . '</button>';
    }
    $staff_html = '';
    foreach ( $staff_arr as $st ) {
        $staff_html .= '<button type="button" class="rvf-bubble" data-val="' . esc_attr( $st ) . '">' . esc_html( $st ) . '</button>';
    }

    $share_btns = '';
    if ( $rv['google_url'] ) {
        $share_btns .= '<a href="' . esc_url( $rv['google_url'] ) . '" target="_blank" rel="noopener" class="rvf-share-btn rvf-share-google" id="' . $uid . '-share-google"><i class="fa-brands fa-google"></i> Google</a>';
    }
    if ( $rv['facebook_url'] ) {
        $share_btns .= '<a href="' . esc_url( $rv['facebook_url'] ) . '" target="_blank" rel="noopener" class="rvf-share-btn rvf-share-fb" id="' . $uid . '-share-fb"><i class="fa-brands fa-facebook-f"></i> Facebook</a>';
    }
    if ( $rv['yelp_url'] ) {
        $share_btns .= '<a href="' . esc_url( $rv['yelp_url'] ) . '" target="_blank" rel="noopener" class="rvf-share-btn rvf-share-yelp" id="' . $uid . '-share-yelp"><i class="fa-brands fa-yelp"></i> Yelp</a>';
    }

    ob_start();
    if ( $font['url'] ) echo '<link rel="stylesheet" href="' . esc_url( $font['url'] ) . '"/>';
    if ( ! empty( $rv['hide_page_header'] ) ) echo '<style>header,#masthead,.site-header,.header-wrap,.header-main,[role="banner"]{display:none!important;}</style>';
    ?>
<style>
#<?= $uid ?>{padding-top:<?= $tp ?>;padding-bottom:<?= $bp ?>;font-family:<?= esc_attr($font['stack']) ?>;color:<?= $tc ?>;font-weight:<?= $nw ?>;max-width:560px;margin:0 auto;}
#<?= $uid ?> *{box-sizing:border-box;}
.rvf-progress-wrap{background:<?= $bc ?>;border-radius:9999px;height:6px;margin-bottom:8px;overflow:hidden;}
.rvf-progress-bar{height:100%;border-radius:9999px;background:<?= $pri ?>;transition:width .4s ease;}
.rvf-step-label{font-size:12px;color:<?= $mc ?>;margin-bottom:24px;font-weight:<?= $nw ?>;}
.rvf-panel{display:none;}
.rvf-panel.rvf-active{display:block;}
.rvf-card{background:<?= $bg ?>;border-radius:<?= $cr ?>;padding:2.5rem 2.25rem 3rem;<?= $card_border ?><?= $card_shadow ?>}
.rvf-card h2{margin:0 0 6px;font-size:1.35rem;color:<?= $tc ?>;font-weight:<?= $bw ?>;}
.rvf-card .rvf-subtitle{color:<?= $mc ?>;font-size:.9rem;margin:0 0 1.5rem;}
.rvf-field{margin-bottom:1rem;}
.rvf-field label{display:block;font-size:.85rem;font-weight:<?= $bw ?>;color:<?= $tc ?>;margin-bottom:6px;}
.rvf-field label span{font-weight:<?= $nw ?>;color:<?= $mc ?>;}
.rvf-field input[type=text],.rvf-field input[type=email],.rvf-field input[type=tel],.rvf-field textarea{width:100%;padding:.6rem .85rem;border:1px solid <?= $bc ?>;border-radius:<?= $ir ?>;font-size:.9rem;color:<?= $tc ?>;font-family:inherit;background:<?= $bg ?>;transition:border-color .15s,box-shadow .15s;}
.rvf-field input:focus,.rvf-field textarea:focus{outline:none;border-color:<?= $pri ?>;box-shadow:0 0 0 3px <?= $pri ?>33;}
.rvf-field textarea{resize:vertical;min-height:90px;}
.rvf-field .rvf-err{font-size:.78rem;color:#dc2626;margin-top:4px;display:none;}
.rvf-field.rvf-has-error input,.rvf-field.rvf-has-error textarea{border-color:#dc2626;}
.rvf-field.rvf-has-error .rvf-err{display:block;}
.rvf-stars-wrap{display:flex;gap:10px;justify-content:center;margin:1.2rem 0 .5rem;}
.rvf-star{font-size:2.6rem;cursor:pointer;color:<?= $bc ?>;transition:color .15s,transform .12s;line-height:1;user-select:none;}
.rvf-star:hover,.rvf-star.rvf-lit{color:#f59e0b;}
.rvf-star:hover{transform:scale(1.18);}
.rvf-star-hint{text-align:center;font-size:.82rem;color:<?= $mc ?>;min-height:1.2em;margin-bottom:1.2rem;transition:color .15s;}
.rvf-section-label{font-size:.82rem;font-weight:<?= $bw ?>;color:<?= $mc ?>;margin:1.2rem 0 .6rem;text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:6px;}
.rvf-bubbles{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:.5rem;}
.rvf-bubble{background:<?= $bg ?>;border:1.5px solid <?= $bc ?>;border-radius:9999px;padding:.38rem .9rem;font-size:.82rem;color:<?= $tc ?>;cursor:pointer;transition:background .15s,border-color .15s,color .15s;}
.rvf-bubble:hover{border-color:<?= $pri ?>;color:<?= $pri ?>;}
.rvf-bubble.rvf-sel{background:<?= $pri ?>18;border-color:<?= $pri ?>;color:<?= $pri ?>;font-weight:600;}
.rvf-toggle-row{display:flex;gap:12px;align-items:center;margin:.9rem 0;}
.rvf-toggle-label{font-size:.82rem;font-weight:<?= $bw ?>;color:<?= $mc ?>;min-width:60px;}
.rvf-toggle-btns{display:flex;gap:0;border:1px solid <?= $bc ?>;border-radius:<?= $ir ?>;overflow:hidden;}
.rvf-toggle-btns button{background:<?= $bg ?>;border:none;padding:.4rem .85rem;font-size:.8rem;color:<?= $tc ?>;cursor:pointer;transition:background .12s,color .12s;font-family:inherit;}
.rvf-toggle-btns button.rvf-sel{background:<?= $pri ?>18;color:<?= $pri ?>;font-weight:700;border-bottom:2px solid <?= $pri ?>;}
.rvf-toggle-btns button:hover:not(.rvf-sel){filter:brightness(0.96);}
.rvf-review-box{width:100%;min-height:130px;padding:.8rem 1rem;border:1.5px solid <?= $bc ?>;border-radius:<?= $ir ?>;font-size:.9rem;color:<?= $tc ?>;line-height:1.6;resize:vertical;font-family:inherit;background:<?= $bg ?>;}
.rvf-review-box:focus{outline:none;border-color:<?= $pri ?>;box-shadow:0 0 0 3px <?= $pri ?>33;}
.rvf-review-actions{display:flex;gap:8px;margin:10px 0;}
.rvf-regen-btn,.rvf-copy-btn{flex:1;padding:.5rem .75rem;border-radius:<?= $br ?>;font-size:.84rem;cursor:pointer;font-family:inherit;transition:background .15s,color .15s;display:flex;align-items:center;justify-content:center;gap:6px;border:1px solid;}
.rvf-regen-btn{background:<?= $bg ?>;border-color:<?= $bc ?>;color:<?= $tc ?>;}
.rvf-regen-btn:hover{filter:brightness(0.96);}
.rvf-copy-btn{background:#ecfdf5;border-color:#a7f3d0;color:#047857;}
.rvf-copy-btn:hover{background:#d1fae5;}
.rvf-incentive{background:#fef9ec;border:1px solid #fde68a;border-radius:<?= $ir ?>;padding:.85rem 1rem;font-size:.87rem;color:#92400e;margin:1rem 0;text-align:center;display:flex;align-items:center;justify-content:center;gap:8px;}
.rvf-share-btns{display:flex;gap:10px;flex-wrap:wrap;}
.rvf-share-btn{flex:1;min-width:110px;display:flex;align-items:center;justify-content:center;gap:7px;padding:.65rem 1rem;border-radius:<?= $cr ?>;font-size:.88rem;font-weight:<?= $bw ?>;text-decoration:none;transition:filter .15s,transform .1s;}
.rvf-share-btn:hover{filter:brightness(1.08);transform:translateY(-1px);}
.rvf-share-google{background:<?= $bg ?>;border:1.5px solid <?= $bc ?>;color:<?= $tc ?>;}
.rvf-share-fb{background:#1877f2;color:#fff;border:1.5px solid #1877f2;}
.rvf-share-yelp{background:#d32323;color:#fff;border:1.5px solid #d32323;}
.rvf-btn{width:100%;padding:.8rem 1.5rem;background:<?= $pri ?>;color:#fff;border:none;border-radius:<?= $cr ?>;font-size:1rem;font-weight:<?= $bw ?>;cursor:pointer;margin-top:1.2rem;font-family:inherit;transition:background .15s,transform .1s;display:flex;align-items:center;justify-content:center;gap:8px;}
.rvf-btn:hover{filter:brightness(1.1);transform:translateY(-1px);}
.rvf-btn:disabled{opacity:.65;cursor:not-allowed;transform:none;}
.rvf-back-btn{background:none;border:none;color:<?= $mc ?>;font-size:.84rem;cursor:pointer;padding:0;margin-top:.5rem;font-family:inherit;display:flex;align-items:center;gap:5px;}
.rvf-back-btn:hover{color:<?= $tc ?>;}
.rvf-ty-icon{font-size:3.5rem;text-align:center;margin-bottom:1rem;}
.rvf-ty-title{font-size:1.4rem;font-weight:<?= $bw ?>;color:<?= $tc ?>;margin:0 0 8px;text-align:center;}
.rvf-ty-sub{color:<?= $mc ?>;text-align:center;font-size:.92rem;margin:0;}
@media(max-width:600px){
  #<?= $uid ?>{padding-left:1rem;padding-right:1rem;padding-top:1.5rem;padding-bottom:2rem;}
  .rvf-card{padding:1.5rem 1.25rem 2rem;border-radius:<?= $cr ?>;}
  .rvf-card h2{font-size:1.2rem;}
  .rvf-star{font-size:2.1rem;}
  .rvf-toggle-row{flex-direction:column;align-items:flex-start;gap:6px;}
  .rvf-toggle-label{min-width:unset;}
  .rvf-toggle-btns{flex-wrap:wrap;}
  .rvf-toggle-btns button{flex:1;min-width:0;}
  .rvf-share-btns{flex-direction:column;}
  .rvf-share-btn{min-width:unset;width:100%;}
  .rvf-review-actions{flex-direction:column;}
  .rvf-regen-btn,.rvf-copy-btn{width:100%;}
}
</style>

<div id="<?= $uid ?>">
  <div class="rvf-progress-wrap"><div class="rvf-progress-bar" id="<?= $uid ?>-prog" style="width:25%;"></div></div>
  <div class="rvf-step-label" id="<?= $uid ?>-step">Step 1</div>

  <!-- Panel 1: Name + Email + Stars -->
  <div class="rvf-panel rvf-active rvf-card" id="<?= $uid ?>-s1">
    <h2>How was your experience?</h2>
    <p class="rvf-subtitle">Tell us a little about yourself to get started.</p>
    <div class="rvf-field" id="<?= $uid ?>-f-name">
      <label for="<?= $uid ?>-name">Your Name *</label>
      <input type="text" id="<?= $uid ?>-name" name="name" autocomplete="name" placeholder="Jane Smith"/>
      <div class="rvf-err">Please enter your name.</div>
    </div>
    <div class="rvf-field" id="<?= $uid ?>-f-email">
      <label for="<?= $uid ?>-email">Email Address *</label>
      <input type="email" id="<?= $uid ?>-email" name="email" autocomplete="email" placeholder="jane@example.com"/>
      <div class="rvf-err">Please enter a valid email.</div>
    </div>
    <div class="rvf-stars-wrap" id="<?= $uid ?>-stars">
      <span class="rvf-star" data-v="1"><i class="fa-solid fa-star"></i></span>
      <span class="rvf-star" data-v="2"><i class="fa-solid fa-star"></i></span>
      <span class="rvf-star" data-v="3"><i class="fa-solid fa-star"></i></span>
      <span class="rvf-star" data-v="4"><i class="fa-solid fa-star"></i></span>
      <span class="rvf-star" data-v="5"><i class="fa-solid fa-star"></i></span>
    </div>
    <div class="rvf-star-hint" id="<?= $uid ?>-star-hint">Tap a star to rate your experience</div>
    <button type="button" class="rvf-btn" id="<?= $uid ?>-s1-next" style="display:none;"><i class="fa-solid fa-arrow-right"></i> Continue</button>
  </div>

  <!-- Panel 2 GOOD: Details + tone/length -->
  <div class="rvf-panel rvf-card" id="<?= $uid ?>-s2g">
    <h2>Tell us more!</h2>
    <p class="rvf-subtitle">Your answers help us write a better review.</p>
    <?php if ( $treats_html ): ?>
    <div class="rvf-section-label"><i class="fa-solid fa-syringe"></i> Which treatments did you receive?</div>
    <div class="rvf-bubbles" id="<?= $uid ?>-treat-wrap"><?= $treats_html ?></div>
    <?php endif; ?>
    <?php if ( $staff_html ): ?>
    <div class="rvf-section-label"><i class="fa-solid fa-user-doctor"></i> Who did you see?</div>
    <div class="rvf-bubbles" id="<?= $uid ?>-staff-wrap"><?= $staff_html ?></div>
    <?php endif; ?>
    <div class="rvf-field" id="<?= $uid ?>-f-liked">
      <label for="<?= $uid ?>-liked">What did you like most? *</label>
      <input type="text" id="<?= $uid ?>-liked" name="liked" placeholder="e.g. How gentle the doctor was"/>
      <div class="rvf-err">Please tell us what you liked.</div>
    </div>
    <div class="rvf-field">
      <label for="<?= $uid ?>-extra">Anything else to mention? <span>(optional)</span></label>
      <textarea id="<?= $uid ?>-extra" name="extra" placeholder="Any other thoughts…" rows="2"></textarea>
    </div>
    <div class="rvf-toggle-row">
      <span class="rvf-toggle-label">Length</span>
      <div class="rvf-toggle-btns" id="<?= $uid ?>-len">
        <button type="button" class="rvf-sel" data-v="short">Short</button>
        <button type="button" data-v="detailed">Detailed</button>
      </div>
    </div>
    <div class="rvf-toggle-row">
      <span class="rvf-toggle-label">Tone</span>
      <div class="rvf-toggle-btns" id="<?= $uid ?>-tone">
        <button type="button" class="rvf-sel" data-v="casual">Casual</button>
        <button type="button" data-v="professional">Professional</button>
        <button type="button" data-v="enthusiastic">Enthusiastic</button>
      </div>
    </div>
    <button type="button" class="rvf-btn" id="<?= $uid ?>-s2g-next"><i class="fa-solid fa-wand-magic-sparkles"></i> Generate My Review</button>
    <button type="button" class="rvf-back-btn" id="<?= $uid ?>-s2g-back"><i class="fa-solid fa-chevron-left"></i> Back</button>
  </div>

  <!-- Panel 3 GOOD: Generated review + share -->
  <div class="rvf-panel rvf-card" id="<?= $uid ?>-s3g">
    <h2>Your review is ready!</h2>
    <p class="rvf-subtitle">Feel free to edit it below, then copy and share on your preferred platform.</p>
    <label for="<?= $uid ?>-review-out" class="screen-reader-text" style="position:absolute;left:-9999px;">Generated review text — feel free to edit</label>
    <textarea class="rvf-review-box" id="<?= $uid ?>-review-out" name="review" rows="5" aria-label="Generated review text — feel free to edit"></textarea>
    <div class="rvf-review-actions">
      <button type="button" class="rvf-regen-btn" id="<?= $uid ?>-regen"><i class="fa-solid fa-rotate"></i> Regenerate</button>
      <button type="button" class="rvf-copy-btn" id="<?= $uid ?>-copy"><i class="fa-solid fa-copy"></i> Copy Text</button>
    </div>
    <div class="rvf-incentive"><i class="fa-solid fa-gift"></i> Paste your review on Google, Facebook, or Yelp — it helps others find us!</div>
    <div class="rvf-share-btns"><?= $share_btns ?: '<p style="color:#9ca3af;font-size:.85rem;margin:0;">No review links configured yet — add them in the plugin settings.</p>' ?></div>
    <button type="button" class="rvf-back-btn" id="<?= $uid ?>-s3g-back" style="margin-top:12px;"><i class="fa-solid fa-chevron-left"></i> Back</button>
  </div>

  <!-- Panel 2 BAD: Phone + Feedback -->
  <div class="rvf-panel rvf-card" id="<?= $uid ?>-s2b">
    <h2>We're sorry to hear that.</h2>
    <p class="rvf-subtitle">Your feedback goes directly to our team and stays completely private.</p>
    <div class="rvf-field">
      <label for="<?= $uid ?>-phone">Phone Number <span>(optional — so we can follow up)</span></label>
      <input type="tel" id="<?= $uid ?>-phone" name="phone" autocomplete="tel" placeholder="+1 (555) 000-0000"/>
    </div>
    <div class="rvf-field" id="<?= $uid ?>-f-fbk">
      <label for="<?= $uid ?>-feedback">What can we do better? *</label>
      <textarea id="<?= $uid ?>-feedback" name="feedback" rows="4" placeholder="Please share what went wrong…"></textarea>
      <div class="rvf-err">Please share your feedback before submitting.</div>
    </div>
    <button type="button" class="rvf-btn" id="<?= $uid ?>-s2b-next"><i class="fa-solid fa-paper-plane"></i> Submit Feedback</button>
    <button type="button" class="rvf-back-btn" id="<?= $uid ?>-s2b-back"><i class="fa-solid fa-chevron-left"></i> Back</button>
  </div>

  <!-- Panel 3 BAD: Private thank you -->
  <div class="rvf-panel rvf-card" id="<?= $uid ?>-s3b">
    <div class="rvf-ty-icon" style="color:#16a34a;"><i class="fa-solid fa-circle-check"></i></div>
    <p class="rvf-ty-title">Thank You</p>
    <p class="rvf-ty-sub"><?= $bad_msg ?></p>
  </div>

  <!-- After share: Final thank you -->
  <div class="rvf-panel rvf-card" id="<?= $uid ?>-done">
    <div class="rvf-ty-icon" style="color:#dc2626;"><i class="fa-solid fa-heart"></i></div>
    <p class="rvf-ty-title">Thank you so much!</p>
    <p class="rvf-ty-sub">Your review means the world to us and helps future patients find their way here.</p>
    <div id="<?= $uid ?>-done-review" style="display:none;margin-top:1.25rem;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:1rem 1.1rem;font-size:.875rem;line-height:1.65;color:#374151;text-align:left;font-style:italic;"></div>
  </div>
</div>

<script>
(function(){
var uid = '<?= $uid ?>';
var clinic = <?= json_encode( $rv['clinic_name'] ?: get_bloginfo( 'name' ) ) ?>;
var rvConfig = {
  ajaxUrl:    <?= json_encode( admin_url( 'admin-ajax.php' ) ) ?>,
  nonce:      <?= json_encode( wp_create_nonce( 'cfg_review_submit' ) ) ?>,
  keywords:   <?= json_encode( $kw_arr ) ?>
};

var d = { name:'', email:'', stars:0, path:'',
  treatments:[], staff:[], liked:'', extra:'',
  tone:'casual', length:'short',
  phone:'', feedback:'', review:'', submitted:false };

function $i(s){ return document.getElementById(uid+'-'+s); }
function show(id){ $i(id).classList.add('rvf-active'); }
function hide(id){ $i(id).classList.remove('rvf-active'); }

function setProgress(step, total){
  document.getElementById(uid+'-prog').style.width = Math.round((step/total)*100)+'%';
  document.getElementById(uid+'-step').textContent = 'Step '+step+' of '+total;
}

// ── Stars ──
var starHints = ['','Poor — we can do better','Below average','It was okay','Great experience','Outstanding!'];
var stars = document.querySelectorAll('#'+uid+'-stars .rvf-star');
stars.forEach(function(s){
  s.addEventListener('mouseenter', function(){
    var v = +s.getAttribute('data-v');
    stars.forEach(function(x){ x.classList.toggle('rvf-lit', +x.getAttribute('data-v')<=v); });
    $i('star-hint').textContent = starHints[v];
    $i('star-hint').style.color = v<=3 ? '#dc2626' : v===4 ? '#d97706' : '#16a34a';
  });
  s.addEventListener('mouseleave', function(){
    stars.forEach(function(x){ x.classList.toggle('rvf-lit', +x.getAttribute('data-v')<=d.stars); });
    $i('star-hint').textContent = d.stars ? starHints[d.stars] : 'Tap a star to rate your experience';
    $i('star-hint').style.color = d.stars ? (d.stars<=3?'#dc2626':d.stars===4?'#d97706':'#16a34a') : '';
  });
  s.addEventListener('click', function(){
    d.stars = +s.getAttribute('data-v');
    stars.forEach(function(x){ x.classList.toggle('rvf-lit', +x.getAttribute('data-v')<=d.stars); });
    $i('star-hint').textContent = starHints[d.stars];
    $i('star-hint').style.color = d.stars<=3 ? '#dc2626' : d.stars===4 ? '#d97706' : '#16a34a';
    $i('s1-next').style.display = '';
    setProgress(1, d.stars>=4 ? 4 : 3);
  });
});

// ── Bubbles ──
function initBubbles(wrapId, arr){
  var wrap = document.getElementById(uid+'-'+wrapId);
  if (!wrap) return;
  wrap.querySelectorAll('.rvf-bubble').forEach(function(b){
    b.addEventListener('click', function(){
      b.classList.toggle('rvf-sel');
      var v = b.getAttribute('data-val'), idx = arr.indexOf(v);
      if (idx>=0) arr.splice(idx,1); else arr.push(v);
    });
  });
}
initBubbles('treat-wrap', d.treatments);
initBubbles('staff-wrap', d.staff);

// ── Toggle buttons ──
function initToggles(wrapId, key){
  var wrap = $i(wrapId);
  if (!wrap) return;
  wrap.querySelectorAll('button').forEach(function(b){
    b.addEventListener('click', function(){
      wrap.querySelectorAll('button').forEach(function(x){ x.classList.remove('rvf-sel'); });
      b.classList.add('rvf-sel');
      d[key] = b.getAttribute('data-v');
    });
  });
}
initToggles('len', 'length');
initToggles('tone', 'tone');

// ── Validation ──
function validateField(fId, inputId, testFn){
  var f = document.getElementById(uid+'-f-'+fId);
  var inp = document.getElementById(uid+'-'+inputId);
  if (!f||!inp) return true;
  var ok = testFn(inp.value.trim());
  f.classList.toggle('rvf-has-error', !ok);
  return ok;
}

// ── Review generator ──
function rvPick(arr){ return arr[Math.floor(Math.random()*arr.length)]; }

function rvGenerate(){
  var treats  = d.treatments.length ? d.treatments.join(' and ') : null;
  var staffStr = d.staff.length ? d.staff.join(' and ') : null;
  var kw = rvConfig.keywords.length ? rvPick(rvConfig.keywords) : null;
  var det = d.length === 'detailed';

  var T = {
    casual:{
      openers:[
        'Really happy with my experience at '+clinic+'!',
        'Just had a great visit to '+clinic+' and had to leave a review.',
        'Been going to '+clinic+' for a while now — they never disappoint.',
        'Honestly, '+clinic+' is one of the best dental offices I\'ve been to.',
        'So glad I found '+clinic+' — highly recommend!',
        'Cannot say enough good things about '+clinic+'.',
        'Went to '+clinic+' for the first time and already planning my next visit.',
      ],
      treat_parts: treats ? [
        'Had my '+treats+' done and it was quick and painless.',
        'Got '+treats+' and was surprised at how smooth everything went.',
        'They took care of my '+treats+' and the results are amazing.',
        'Came in for '+treats+' and left feeling great about it.',
      ] : [],
      staff_parts: staffStr ? [
        staffStr+' was super nice and made me feel comfortable the whole time.',
        staffStr+' really took the time to explain everything clearly.',
        'Shoutout to '+staffStr+' for being so patient and friendly!',
        staffStr+' was incredibly kind — you can tell they genuinely care.',
      ] : [],
      liked_parts:[
        d.liked+' — that was a big deal for me.',
        'What stood out the most was '+d.liked+'.',
        'I especially loved '+d.liked+'.',
        'The thing that really got me was '+d.liked+'.',
      ],
      kw_parts: kw ? [
        'The '+kw+' made a real difference.',
        'Big fan of the '+kw+' — really appreciated that.',
        'Worth mentioning: the '+kw+'. Loved it.',
      ] : [],
      detail_extras:[
        'The office is super clean and modern, and the wait was minimal.',
        'Booking was easy and they were right on time for my appointment.',
        'Parking was a breeze and the whole visit was stress-free.',
        'The whole team was friendly from the front desk to the doctor.',
        'I usually dread dental visits but this one was genuinely easy.',
      ],
      closers:[
        '10/10 would recommend to anyone!',
        'Will definitely be coming back!',
        'Highly recommend if you\'re looking for a great dentist.',
        '5 stars, no question.',
        'Already told my friends about this place!',
        'Would not go anywhere else.',
      ],
    },
    professional:{
      openers:[
        'I recently visited '+clinic+' and was thoroughly impressed.',
        clinic+' delivered an exceptional standard of care from start to finish.',
        'My experience at '+clinic+' exceeded my expectations in every regard.',
        'I would like to commend '+clinic+' for their outstanding service.',
        clinic+' sets the bar for what quality dental care should look like.',
        'Having visited several dental practices over the years, '+clinic+' stands apart.',
        'I am pleased to highly recommend '+clinic+' based on my recent experience.',
      ],
      treat_parts: treats ? [
        'I received '+treats+', and the quality of care was exemplary.',
        'The '+treats+' procedure was handled with great precision and professionalism.',
        'I underwent '+treats+' and the results surpassed my expectations.',
        'The team performed '+treats+' with skill and attentiveness I deeply appreciated.',
      ] : [],
      staff_parts: staffStr ? [
        staffStr+' demonstrated exceptional expertise while ensuring my comfort throughout.',
        'I was particularly impressed by '+staffStr+', who explained each step with clarity.',
        staffStr+' was highly knowledgeable, attentive, and genuinely caring.',
        'The professionalism of '+staffStr+' was evident in every interaction.',
      ] : [],
      liked_parts:[
        d.liked+' truly set this practice apart from others I have visited.',
        'Of particular note was '+d.liked+', which greatly enhanced my experience.',
        'The aspect I valued most was '+d.liked+'.',
        d.liked+' reflects the high standards this clinic holds itself to.',
      ],
      kw_parts: kw ? [
        'I was also impressed by the '+kw+', which speaks to the quality of this practice.',
        'Worth noting is the '+kw+', which contributed greatly to my overall satisfaction.',
        'The '+kw+' made a lasting positive impression.',
      ] : [],
      detail_extras:[
        'The facility is immaculately maintained and equipped with modern dental technology.',
        'The front desk staff managed scheduling and communication with efficiency and warmth.',
        'Wait times were minimal, and I felt my time was respected throughout.',
        'The clinic\'s commitment to cleanliness and patient safety was evident at every stage.',
        'The practice clearly prioritizes patient education and informed decision-making.',
      ],
      closers:[
        'I would not hesitate to recommend '+clinic+' to family, friends, and colleagues.',
        'I will certainly be returning for all my future dental needs.',
        clinic+' has earned my full trust and highest recommendation.',
        'Without reservation, I give '+clinic+' my highest rating.',
        'I strongly encourage anyone seeking exceptional dental care to visit '+clinic+'.',
      ],
    },
    enthusiastic:{
      openers:[
        'I absolutely LOVE '+clinic+' — best dental office I\'ve ever been to!!',
        'OH WOW, '+clinic+' is incredible and I cannot recommend them enough!!',
        clinic+' is AMAZING and you need to book an appointment like yesterday!!',
        'Just had the most fantastic experience at '+clinic+' and I\'m still buzzing!!',
        'If I could give '+clinic+' ten stars, I absolutely would — they are THAT good!!',
        'I\'ve been to a lot of dentists but '+clinic+' is on a completely different level!!',
        'Running to leave this review because '+clinic+' genuinely blew my mind!!',
      ],
      treat_parts: treats ? [
        'I got '+treats+' done and OH MY GOODNESS the results are beyond stunning!!',
        'They did my '+treats+' and I am completely blown away by how great it turned out!',
        'My '+treats+' experience was beyond anything I could have hoped for — just WOW!!',
        'Cannot stop talking about my '+treats+' results — absolutely perfect!!',
      ] : [],
      staff_parts: staffStr ? [
        staffStr+' is an absolute ROCKSTAR — so kind, so talented, just the very best!!',
        'I cannot rave enough about '+staffStr+' — truly world-class care!!',
        'HUGE shoutout to '+staffStr+' for making me feel so welcome and cared for!!',
        staffStr+' went above and beyond in every single way — truly exceptional!!',
      ] : [],
      liked_parts:[
        d.liked+' completely blew my mind — what an amazing touch!!',
        'The thing that WOWED me most was '+d.liked+'. Just incredible.',
        'I\'m still raving about '+d.liked+' to absolutely everyone I know!!',
        d.liked+' is something I\'ve never experienced anywhere else — loved it so much!!',
      ],
      kw_parts: kw ? [
        'The '+kw+' was a total game-changer — loved every second of it!!',
        'Also completely obsessed with the '+kw+' — such an amazing detail!!',
        'The '+kw+' honestly made my whole day so much better!!',
      ] : [],
      detail_extras:[
        'The office is GORGEOUS — clean, bright, modern, and so incredibly inviting!!',
        'They run right on time which I never expected but absolutely LOVED!!',
        'The whole vibe is so calm and welcoming — zero dental anxiety here!!',
        'Parking was easy and everything from check-in to checkout was completely seamless!!',
        'The entire team — front desk, assistants, doctors — ALL absolutely amazing!!',
      ],
      closers:[
        'If you\'re even slightly on the fence — JUST GO. You will NOT regret it!!',
        'Already booked my next appointment and I literally cannot wait to go back!!',
        'HIGHLY HIGHLY HIGHLY recommend '+clinic+' to every single person I know!!',
        '5 stars is not enough — this place deserves a million!!',
        'Telling every single person I know to go here — YOU NEED THIS!!',
      ],
    },
  };

  var tpl = T[d.tone] || T.casual;
  var parts = [];
  parts.push(rvPick(tpl.openers));
  if (tpl.treat_parts.length) parts.push(rvPick(tpl.treat_parts));
  if (tpl.staff_parts.length) parts.push(rvPick(tpl.staff_parts));
  if (d.liked) parts.push(rvPick(tpl.liked_parts));
  if (det) {
    parts.push(rvPick(tpl.detail_extras));
    if (tpl.kw_parts.length) parts.push(rvPick(tpl.kw_parts));
    if (d.extra) parts.push(d.extra);
  } else {
    if (tpl.kw_parts.length && Math.random()>0.45) parts.push(rvPick(tpl.kw_parts));
  }
  parts.push(rvPick(tpl.closers));
  return parts.join(' ');
}

// ── Navigation ──
$i('s1-next').addEventListener('click', function(){
  var okName  = validateField('name',  'name',  function(v){ return v.length>=2; });
  var okEmail = validateField('email', 'email', function(v){ return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); });
  if (!okName||!okEmail) return;
  if (!d.stars){ $i('star-hint').textContent='Please tap a star to rate your experience.'; $i('star-hint').style.color='#dc2626'; return; }
  d.name  = document.getElementById(uid+'-name').value.trim();
  d.email = document.getElementById(uid+'-email').value.trim();
  d.path  = d.stars>=4 ? 'good' : 'bad';
  hide('s1');
  if (d.path==='good'){ show('s2g'); setProgress(2,4); }
  else                { show('s2b'); setProgress(2,3); }
});

$i('s2g-back').addEventListener('click', function(){ hide('s2g'); show('s1'); setProgress(1, d.stars>=4?4:3); });

$i('s2g-next').addEventListener('click', function(){
  if (!validateField('liked','liked',function(v){ return v.length>=2; })) return;
  d.liked  = document.getElementById(uid+'-liked').value.trim();
  d.extra  = document.getElementById(uid+'-extra').value.trim();
  d.review = rvGenerate();
  document.getElementById(uid+'-review-out').value = d.review;
  hide('s2g'); show('s3g'); setProgress(3,4);
  submitToServer('good');
});

$i('s3g-back').addEventListener('click', function(){ hide('s3g'); show('s2g'); setProgress(2,4); });

$i('regen').addEventListener('click', function(){
  d.review = rvGenerate();
  document.getElementById(uid+'-review-out').value = d.review;
});

$i('copy').addEventListener('click', function(){
  var ta = document.getElementById(uid+'-review-out');
  d.review = ta.value;
  if (navigator.clipboard) {
    navigator.clipboard.writeText(d.review);
  } else {
    ta.select(); document.execCommand('copy');
  }
  var btn = $i('copy');
  btn.innerHTML = '<i class="fa-solid fa-check"></i> Copied!';
  setTimeout(function(){ btn.innerHTML='<i class="fa-solid fa-copy"></i> Copy Text'; }, 2200);
});

document.querySelectorAll('#<?= $uid ?> .rvf-share-btn').forEach(function(el){
  el.addEventListener('click', function(){
    setTimeout(function(){
      hide('s3g'); show('done'); setProgress(4,4);
      var rev = (document.getElementById(uid+'-review-out')||{}).value || d.review;
      var box = document.getElementById(uid+'-done-review');
      if (box && rev) { box.textContent = rev; box.style.display = 'block'; }
    }, 700);
  });
});

$i('s2b-back').addEventListener('click', function(){ hide('s2b'); show('s1'); setProgress(1,3); });

$i('s2b-next').addEventListener('click', function(){
  if (!validateField('fbk','feedback',function(v){ return v.length>=5; })) return;
  d.phone    = document.getElementById(uid+'-phone').value.trim();
  d.feedback = document.getElementById(uid+'-feedback').value.trim();
  var btn = $i('s2b-next');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Sending…';
  submitToServer('bad', function(){
    hide('s2b'); show('s3b'); setProgress(3,3);
  });
});

// ── AJAX submit ──
function submitToServer(path, cb){
  if (d.submitted && path==='good') { if(cb) cb(); return; }
  d.submitted = true;
  d.review = (document.getElementById(uid+'-review-out')||{}).value || d.review;
  var fd = new FormData();
  fd.append('action',     'cfg_review_submit');
  fd.append('nonce',      rvConfig.nonce);
  fd.append('name',       d.name);
  fd.append('email',      d.email);
  fd.append('stars',      d.stars);
  fd.append('path',       path);
  fd.append('treatments', d.treatments.join(', '));
  fd.append('staff',      d.staff.join(', '));
  fd.append('liked',      d.liked);
  fd.append('review',     d.review);
  fd.append('phone',      d.phone);
  fd.append('feedback',   d.feedback);
  fd.append('tone',       d.tone);
  fd.append('length',     d.length);
  <?= cfg_fresh_nonce_js() ?>
  window.cfgFreshNonce(rvConfig.ajaxUrl, 'cfg_review_submit', rvConfig.nonce).then(function(n){ fd.set('nonce', n); return fetch(rvConfig.ajaxUrl, { method:'POST', body:fd }); })
    .then(function(r){ return r.json(); })
    .catch(function(){})
    .finally(function(){ if(cb) cb(); });
}
})();
</script>
<?php
    return ob_get_clean();
}

// ═══════════════════════════════════════════════════════════════
//  REVIEW FORM — AJAX HANDLER
// ═══════════════════════════════════════════════════════════════
add_action( 'wp_ajax_cfg_review_submit',        'cfg_review_ajax_submit' );
add_action( 'wp_ajax_nopriv_cfg_review_submit', 'cfg_review_ajax_submit' );

add_action( 'wp_ajax_cfg_track',        'cfg_ajax_track_event' );
add_action( 'wp_ajax_nopriv_cfg_track', 'cfg_ajax_track_event' );

/**
 * Post/page ID of the current front-end request, or 0 when the request isn't a single post/page
 * (archives return a term/user ID from get_queried_object_id(), which must not be stored as a page_id).
 */
function cfg_current_page_id() {
    if ( is_admin() ) return 0;
    if ( ! is_singular() && ! is_home() ) return 0;
    // get_queried_object_id() is more reliable in wp_footer than get_the_ID() (which depends on the loop being active).
    $page_id = (int) get_queried_object_id();
    if ( ! $page_id && is_singular() ) $page_id = (int) get_the_ID();
    return $page_id;
}

/** 'implant' / 'aligner' when $page_id is a configured landing page, otherwise null. */
function cfg_landing_form_type( $page_id ) {
    if ( ! $page_id ) return null;
    $s         = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $imp_pages = array_map( 'intval', (array)( $s['imp_landing_pages'] ?? [] ) );
    $alg_pages = array_map( 'intval', (array)( $s['alg_landing_pages'] ?? [] ) );
    if ( in_array( $page_id, $imp_pages, true ) ) return 'implant';
    if ( in_array( $page_id, $alg_pages, true ) ) return 'aligner';
    return null;
}

/**
 * Every form $page_id is a landing page for: implant/aligner (same as cfg_landing_form_type) plus 'contact'
 * when the page is in contact_landing_pages. Call tracking keeps using cfg_landing_form_type() unchanged.
 */
function cfg_landing_form_types( $page_id ) {
    $types = [];
    $main  = cfg_landing_form_type( $page_id );
    if ( $main ) $types[] = $main;
    if ( $page_id ) {
        $s        = get_option( CFG_OPTION, [] ) + cfg_defaults();
        $ct_pages = array_map( 'intval', (array)( $s['contact_landing_pages'] ?? [] ) );
        if ( in_array( $page_id, $ct_pages, true ) ) $types[] = 'contact';
    }
    return $types;
}

/**
 * JS expression: full URL of this session's landing page for $form_type (stored by the landing tracker),
 * else the page the form is on. Sent with each submission and saved as entry meta 'landing'.
 */
function cfg_landing_url_js( $form_type ) {
    $key = wp_json_encode( 'cfg_landing_url_' . sanitize_key( $form_type ) );
    return "(function(){var u='';try{u=sessionStorage.getItem({$key})||'';}catch(e){}return u||location.href.split('#')[0];})()";
}

/** JS expression: current page/post ID — the server-side value, else WordPress's page-id-N / postid-N body class. */
function cfg_page_id_js() {
    $id = (int) cfg_current_page_id();
    return "(function(){var p='{$id}';if(p==='0'){var m=((document.body&&document.body.className)||'').match(/\\b(?:page-id|postid)-(\\d+)\\b/);if(m)p=m[1];}return p;})()";
}

/** Landing URL posted with a contact/aligner/implant submission, else the page the form was on (referer). */
function cfg_lead_landing_url() {
    $url = esc_url_raw( wp_unslash( $_POST['cfg_landing'] ?? '' ), [ 'http', 'https' ] );
    if ( $url === '' ) $url = esc_url_raw( (string) wp_get_referer(), [ 'http', 'https' ] );
    return substr( $url, 0, 500 );
}

add_action( 'wp_footer', 'cfg_landing_page_tracker' );
function cfg_landing_page_tracker() {
    if ( is_admin() ) return;

    $page_id   = cfg_current_page_id();
    $s         = get_option( CFG_OPTION, [] ) + cfg_defaults();
    $imp_pages = array_map( 'intval', (array)( $s['imp_landing_pages'] ?? [] ) );
    $alg_pages = array_map( 'intval', (array)( $s['alg_landing_pages'] ?? [] ) );
    $ct_pages  = array_map( 'intval', (array)( $s['contact_landing_pages'] ?? [] ) );
    $types     = cfg_landing_form_types( $page_id );

    // Admin-only debug breadcrumb — view-source on any page to confirm what the tracker sees.
    if ( current_user_can( 'manage_options' ) ) {
        echo "\n<!-- CFG Landing Tracker · page_id={$page_id} · implant_pages=" . wp_json_encode( $imp_pages ) . " · aligner_pages=" . wp_json_encode( $alg_pages ) . " · contact_pages=" . wp_json_encode( $ct_pages ) . " · matched_form_type=" . ( $types ? implode( ',', $types ) : 'none' ) . " -->\n";
    }

    if ( ! $types ) return;

    $ajax_url = admin_url( 'admin-ajax.php' );
    foreach ( $types as $form_type ) {
        // Same session key the form itself uses (cfg_sid_contact / cfg_sid_implant / cfg_sid_aligner),
        // so the later submission's events share this session_id.
        $sid_key     = 'cfg_sid_' . $form_type;
        $landing_key = 'cfg_landing_' . $form_type;
        $url_key     = 'cfg_landing_url_' . $form_type;
        ?>
    <script>
    (function(){
        try {
            var sid = sessionStorage.getItem('<?= esc_js($sid_key) ?>');
            if (!sid) { sid = Math.random().toString(36).slice(2)+Date.now().toString(36); sessionStorage.setItem('<?= esc_js($sid_key) ?>', sid); }
            // One landing page per session: the first marketing page wins and is never overwritten.
            if (sessionStorage.getItem('<?= esc_js($landing_key) ?>')) return;
            sessionStorage.setItem('<?= esc_js($landing_key) ?>', '1');
            if (!sessionStorage.getItem('<?= esc_js($url_key) ?>')) sessionStorage.setItem('<?= esc_js($url_key) ?>', location.href.split('#')[0]);
            var fd = new FormData();
            fd.append('action','cfg_track');
            fd.append('form_type','<?= esc_js($form_type) ?>');
            fd.append('event_type','landing');
            fd.append('step_key', String(<?= (int)$page_id ?>));
            fd.append('session_id', sid);
            fd.append('page_id', '<?= (int)$page_id ?>');
            fd.append('page_url', location.href.split('#')[0]);
            fetch('<?= esc_js($ajax_url) ?>', { method:'POST', body: fd, credentials:'same-origin' }).catch(function(){});
        } catch(e) {}
    })();
    </script>
        <?php
    }
}

// Call-click tracking: one delegated listener for every a[href^="tel:"] on the front end.
// Fire-and-forget (keepalive) so the dialer opens immediately — never preventDefault().
add_action( 'wp_footer', 'cfg_call_click_tracker' );
function cfg_call_click_tracker() {
    if ( is_admin() ) return;
    $page_id   = cfg_current_page_id();
    $form_type = cfg_landing_form_type( $page_id ) ?: 'site';
    $sid_key   = 'cfg_sid_' . $form_type;
    ?>
    <script>
    (function(){
        var AJAX = <?= wp_json_encode( admin_url( 'admin-ajax.php' ) ) ?>, last = {};
        document.addEventListener('click', function(e){
            try {
                var a = e.target && e.target.closest ? e.target.closest('a[href^="tel:"]') : null;
                if (!a) return;
                var num = (a.getAttribute('href') || '').slice(4);
                try { num = decodeURIComponent(num); } catch(_) {}
                num = num.trim().slice(0, 100);
                var now = Date.now();
                if (last[num] && now - last[num] < 2000) return;
                last[num] = now;
                var sid = '';
                try {
                    sid = sessionStorage.getItem(<?= wp_json_encode( $sid_key ) ?>);
                    if (!sid) { sid = Math.random().toString(36).slice(2)+Date.now().toString(36); sessionStorage.setItem(<?= wp_json_encode( $sid_key ) ?>, sid); }
                } catch(_) {}
                var fd = new FormData();
                fd.append('action','cfg_track');
                fd.append('form_type', <?= wp_json_encode( $form_type ) ?>);
                fd.append('event_type','call');
                fd.append('step_key', num);
                fd.append('session_id', sid || '');
                fd.append('page_id', '<?= (int) $page_id ?>');
                fd.append('page_url', location.href.split('#')[0]);
                fetch(AJAX, { method:'POST', body: fd, credentials:'same-origin', keepalive: true }).catch(function(){});
            } catch(_) {}
        }, true);
    })();
    </script>
    <?php
}

function cfg_ajax_track_event() {
    global $wpdb;
    $form_type  = sanitize_key( $_POST['form_type']  ?? '' );
    $event_type = sanitize_key( $_POST['event_type'] ?? '' );
    $step_key   = sanitize_text_field( $_POST['step_key']   ?? '' );
    $session_id = sanitize_text_field( $_POST['session_id'] ?? '' );
    $page_id    = absint( $_POST['page_id'] ?? 0 );
    $page_url   = substr( esc_url_raw( wp_unslash( $_POST['page_url'] ?? '' ) ), 0, 500 );
    $allowed_forms  = [ 'contact', 'aligner', 'implant', 'site' ];
    $allowed_events = [ 'view', 'start', 'step', 'complete', 'landing', 'call' ];
    if ( ! in_array( $form_type, $allowed_forms, true ) || ! in_array( $event_type, $allowed_events, true ) ) {
        wp_send_json_error(); return;
    }
    // 'site' only exists for call clicks on pages that aren't a configured landing page.
    if ( $form_type === 'site' && $event_type !== 'call' ) {
        wp_send_json_error(); return;
    }
    $wpdb->insert( $wpdb->prefix . 'cfg_events', [
        'form_type'  => $form_type,
        'event_type' => $event_type,
        'step_key'   => substr( $step_key, 0, 100 ),
        'session_id' => substr( $session_id, 0, 64 ),
        'page_id'    => $page_id,
        'page_url'   => $page_url,
        'created_at' => current_time( 'mysql' ),
    ] );
    wp_send_json_success();
}

function cfg_review_ajax_submit() {
    if ( ! cfg_verify_public_nonce( $_POST['nonce'] ?? '', 'cfg_review_submit' ) ) {
        wp_send_json_error( 'Security check failed. Please refresh and try again.' );
    }

    $rv  = cfg_review_get();
    $s   = cfg_get();

    $name     = sanitize_text_field(    $_POST['name']       ?? '' );
    $email    = sanitize_email(         $_POST['email']      ?? '' );
    $path     = sanitize_text_field(    $_POST['path']       ?? '' );
    $stars    = absint(                 $_POST['stars']      ?? 0 );
    $treats   = sanitize_text_field(    $_POST['treatments'] ?? '' );
    $staff    = sanitize_text_field(    $_POST['staff']      ?? '' );
    $liked    = sanitize_text_field(    $_POST['liked']      ?? '' );
    $review   = sanitize_textarea_field($_POST['review']     ?? '' );
    $phone    = sanitize_text_field(    $_POST['phone']      ?? '' );
    $feedback = sanitize_textarea_field($_POST['feedback']   ?? '' );
    $tone     = sanitize_text_field(    $_POST['tone']       ?? '' );
    $len      = sanitize_text_field(    $_POST['length']     ?? '' );

    $names = explode( ' ', trim( $name ), 2 );
    $first = $names[0] ?? $name;
    $last  = isset( $names[1] ) ? $names[1] : '';

    $meta = array_filter( [
        'path'       => $path,
        'stars'      => $stars,
        'treatments' => $treats,
        'staff'      => $staff,
        'liked'      => $liked,
        'review'     => $review,
        'phone'      => $phone,
        'feedback'   => $feedback,
        'tone'       => $tone,
        'length'     => $len,
    ] );

    $ghl_ok = false;
    if ( ! empty( $s['ghl_api_key'] ) && ! empty( $s['ghl_location_id'] ) ) {
        $sentiment = $path === 'good' ? 'positive' : 'negative';
        $custom    = [];
        $field_map = [
            $rv['ghl_sentiment']  => $sentiment,
            $rv['ghl_stars']      => (string) $stars,
            $rv['ghl_review']     => $review,
            $rv['ghl_treatments'] => $treats,
            $rv['ghl_staff']      => $staff,
            $rv['ghl_feedback']   => $feedback,
        ];
        $custom[] = [ 'key' => 'latest_form_date', 'field_value' => current_time( 'M j, Y g:i A' ) ];
        foreach ( $field_map as $key => $val ) {
            if ( $key !== '' && $val !== '' ) {
                $key = preg_replace( '/^contact\./', '', $key );
                $custom[] = [ 'key' => $key, 'field_value' => $val ];
            }
        }
        $payload = [
            'firstName'  => $first,
            'lastName'   => $last,
            'email'      => $email,
            'phone'      => $phone,
            'locationId' => $s['ghl_location_id'],
            'source'     => 'Review Form',
            'tags'       => [ 'review-form', $path === 'good' ? 'review-positive' : 'review-negative' ],
        ];
        if ( $custom ) $payload['customFields'] = $custom;

        $response = wp_remote_post( 'https://services.leadconnectorhq.com/contacts/upsert', [
            'headers' => [
                'Authorization' => 'Bearer ' . $s['ghl_api_key'],
                'Content-Type'  => 'application/json',
                'Version'       => '2021-07-28',
            ],
            'body'    => wp_json_encode( $payload ),
            'timeout' => 15,
        ] );

        if ( ! is_wp_error( $response ) ) {
            $code   = wp_remote_retrieve_response_code( $response );
            $body   = json_decode( wp_remote_retrieve_body( $response ), true );
            $ghl_ok = ( $code === 200 || $code === 201 );
            $meta['_ghl_http_code'] = $code;
            $meta['_ghl_response']  = $body;
        }
    }

    cfg_log_entry( 'review', $first, $last, $email, $phone, $meta, $ghl_ok ? 'ok' : 'error' );
    wp_send_json_success( 'ok' );
}

/* ═══════════════════════════════════════════════════════════════
 * Traffic source of the visit (same as Pack Once / CFT Storage).
 * In every page's head, so it is caught on whichever page the visit starts.
 * Saved once per visit in sessionStorage 'lead_src' and never overwritten
 * during it: the referring site ("(direct)" if none or our own site, max 500
 * chars) and the campaign / click IDs of the landing address (also the
 * *_custom names the Google Ads suffix on this account uses). Each lead form
 * sends it as `src`; it is stored with the entry for the source reports.
 * Nothing else about the visitor is stored, and a missing value never stops a form.
 * ═══════════════════════════════════════════════════════════════ */
add_action( 'wp_head', 'cfg_lead_src_script', 1 );
function cfg_lead_src_script() {
    if ( is_admin() ) return;
    echo "<script>" . <<<'JS'
(function(){var K='lead_src';
try{if(!sessionStorage.getItem(K)){var r=document.referrer||'',x=false;
try{x=!!r&&new URL(r).hostname.replace(/^www\./,'')!==location.hostname.replace(/^www\./,'');}catch(e){}
var o={referrer:x?r.slice(0,500):'(direct)'},q=new URLSearchParams(location.search),
A={utm_source:['utm_source','utmsource_custom'],utm_medium:['utm_medium','utmmedium_custom'],utm_campaign:['utm_campaign','utmcampaign_custom'],utm_term:['utm_term','utmterm_custom'],utm_content:['utm_content','utmcontent_custom'],gclid:['gclid','gclid_custom'],gbraid:['gbraid'],wbraid:['wbraid'],fbclid:['fbclid'],msclkid:['msclkid']};
for(var k in A){for(var i=0;i<A[k].length;i++){var v=String(q.get(A[k][i])||'').trim();if(v){o[k]=v.slice(0,500);break;}}}
sessionStorage.setItem(K,JSON.stringify(o));}}catch(e){}})();
JS
    . "</script>\n";
}

/**
 * The visit's traffic source posted with a lead as `src` (JSON from sessionStorage 'lead_src'):
 * only the known keys, plain text, max 500 chars each. Never throws — a missing or bad value gives [].
 */
function cfg_lead_src(): array {
    $out = [];
    try {
        $raw = isset( $_POST['src'] ) ? wp_unslash( $_POST['src'] ) : '';
        if ( is_string( $raw ) && strlen( $raw ) > 20000 ) return $out;
        $in = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
        if ( ! is_array( $in ) ) return $out;
        foreach ( [ 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid' ] as $k ) {
            if ( ! isset( $in[ $k ] ) || ! is_scalar( $in[ $k ] ) ) continue;
            $v = wp_check_invalid_utf8( wp_strip_all_tags( (string) $in[ $k ] ), true );
            $v = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $v ) );
            $v = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 500 ) : substr( $v, 0, 500 );
            if ( $v !== '' ) $out[ $k ] = $v;
        }
    } catch ( \Throwable $e ) {
        return [];
    }
    return $out;
}
