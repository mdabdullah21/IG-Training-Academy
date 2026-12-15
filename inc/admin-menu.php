<?php
/**
 * One admin menu for the whole platform: "I&G Academy".
 * Overview · Courses · Categories · Bookings · Businesses · Checklist · Settings · Theme Setup · Guides
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MDV_ADMIN_MENU', 'mdv-safety-platform' );

add_action( 'admin_menu', function() {
	add_menu_page(
		__( 'I&G Academy', 'mdv-safety' ),
		__( 'I&G Academy', 'mdv-safety' ),
		'manage_options',
		MDV_ADMIN_MENU,
		'mdv_render_admin_overview_page',
		'dashicons-welcome-learn-more',
		3
	);

	$sub = array(
		array( __( 'Overview', 'mdv-safety' ), MDV_ADMIN_MENU, 'mdv_render_admin_overview_page', 'manage_options' ),
		array( __( 'All Courses', 'mdv-safety' ), 'edit.php?post_type=hs_course', null, 'edit_posts' ),
		array( __( 'Add New Course', 'mdv-safety' ), 'post-new.php?post_type=hs_course', null, 'edit_posts' ),
		array( __( 'Course Categories', 'mdv-safety' ), 'edit-tags.php?taxonomy=hs_course_category&post_type=hs_course', null, 'manage_categories' ),
		array( __( 'Bookings & Accounting', 'mdv-safety' ), 'mdv-bookings', 'mdv_render_admin_bookings_page', 'manage_options' ),
		array( __( 'Learners & Members', 'mdv-safety' ), 'mdv-learners', 'mdv_render_admin_learners_page', 'list_users' ),
		array( __( 'Business Accounts', 'mdv-safety' ), 'users.php?role=mdv_business_manager', null, 'list_users' ),
		array( __( 'Launch Checklist', 'mdv-safety' ), 'mdv-launch-checklist', 'mdv_render_launch_checklist_page', 'manage_options' ),
		array( __( 'Platform Settings', 'mdv-safety' ), 'mdv-safety-settings', 'mdv_render_admin_settings_page', 'manage_options' ),
		array( __( 'Theme Setup / Demo Import', 'mdv-safety' ), 'mdv-theme-setup', 'mdv_render_theme_setup_page', 'manage_options' ),
		array( __( 'Video Guides', 'mdv-safety' ), 'mdv-safety-guides', 'mdv_render_admin_guides_page', 'manage_options' ),
	);
	foreach ( $sub as $s ) {
		add_submenu_page( MDV_ADMIN_MENU, $s[0], $s[0], $s[3], $s[1], $s[2] );
	}
}, 9 );

/**
 * Keep the I&G Academy menu open/highlighted on course, category and business-user screens.
 */
add_filter( 'parent_file', function( $parent ) {
	global $current_screen, $submenu_file;
	if ( ! $current_screen ) {
		return $parent;
	}
	if ( 'hs_course' === $current_screen->post_type ) {
		if ( 'edit-tags' === $current_screen->base || 'term' === $current_screen->base ) {
			$submenu_file = 'edit-tags.php?taxonomy=hs_course_category&post_type=hs_course';
		} elseif ( 'post' === $current_screen->base && 'add' === $current_screen->action ) {
			$submenu_file = 'post-new.php?post_type=hs_course';
		} else {
			$submenu_file = 'edit.php?post_type=hs_course';
		}
		return MDV_ADMIN_MENU;
	}
	if ( 'users' === $current_screen->base && isset( $_GET['role'] ) && 'mdv_business_manager' === $_GET['role'] ) {
		$submenu_file = 'users.php?role=mdv_business_manager';
		return MDV_ADMIN_MENU;
	}
	return $parent;
} );

/**
 * Overview: everything at a glance, with progress for every area.
 */
function mdv_ov_course_setup( $course_id ) {
	$format  = get_post_meta( $course_id, '_mdv_format', true ) ?: 'face_to_face';
	$lessons = get_post_meta( $course_id, '_mdv_lessons', true );
	$quiz    = get_post_meta( $course_id, '_mdv_quiz', true );
	$sess    = get_post_meta( $course_id, '_mdv_sessions', true );
	$checks  = array(
		__( 'Photo', 'mdv-safety' )       => has_post_thumbnail( $course_id ),
		__( 'Price', 'mdv-safety' )       => floatval( get_post_meta( $course_id, '_mdv_price', true ) ) > 0,
		__( 'Category', 'mdv-safety' )    => (bool) get_the_terms( $course_id, 'hs_course_category' ),
		__( 'Short intro', 'mdv-safety' ) => '' !== trim( (string) get_post_field( 'post_excerpt', $course_id ) ),
		__( 'Modules', 'mdv-safety' )     => is_array( $lessons ) && count( $lessons ) > 0,
		__( 'Quiz', 'mdv-safety' )        => is_array( $quiz ) && count( $quiz ) > 0,
	);
	if ( 'pre_recorded' === $format ) {
		$has_video = false;
		foreach ( (array) $lessons as $l ) {
			if ( ! empty( $l['videoUrl'] ) && false === strpos( $l['videoUrl'], 'commondatastorage.googleapis.com' ) ) {
				$has_video = true;
				break;
			}
		}
		$checks[ __( 'Own videos', 'mdv-safety' ) ] = $has_video;
	} else {
		$future = false;
		foreach ( (array) $sess as $s ) {
			$ts = strtotime( $s['date'] ?? '' );
			if ( $ts && $ts >= strtotime( 'today' ) ) {
				$future = true;
				break;
			}
		}
		$checks[ __( 'Upcoming dates', 'mdv-safety' ) ] = $future;
	}
	$done = count( array_filter( $checks ) );
	return array(
		'pct'     => intval( round( $done / count( $checks ) * 100 ) ),
		'missing' => array_keys( array_filter( $checks, function( $v ) { return ! $v; } ) ),
	);
}

function mdv_igov_styles() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
		<style>
			.igov{--navy:#1b2a5c;--navy2:#2b3f86;--gold:#c9a24a;--gold2:#e6c878;--ink:#14213d;--muted:#6b7385;--line:#e7e9f0;--bg:#f5f6fa;--green:#16a34a;--red:#dc2626;--blue:#2453d6;max-width:1480px;font-family:Inter,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink)}
			#wpbody-content{background:var(--bg)}
			.igov *{box-sizing:border-box}
			.igov a{text-decoration:none}
			.igov-hero{position:relative;overflow:hidden;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:28px;align-items:center;margin:14px 0 22px;padding:30px 34px;border-radius:22px;background:radial-gradient(120% 140% at 100% 0%,#3a55b5 0%,var(--navy) 55%,#121c40 100%);color:#fff;box-shadow:0 18px 40px -18px rgba(20,33,61,.55)}
			.igov-hero:after{content:"";position:absolute;right:-60px;bottom:-80px;width:280px;height:280px;border-radius:50%;background:radial-gradient(circle,rgba(230,200,120,.28),transparent 65%)}
			.igov-kicker{margin:0;color:var(--gold2);font-size:12px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}
			.igov-hero h1{margin:6px 0 6px;padding:0;color:#fff;font-size:28px;font-weight:800;line-height:1.2}
			.igov-hero p{margin:0;color:rgba(255,255,255,.75);font-size:14px}
			.igov-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:18px;position:relative;z-index:1}
			.igov-btn{display:inline-flex;align-items:center;gap:6px;padding:9px 14px;border-radius:999px;font-size:13px;font-weight:600;color:#fff!important;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);transition:background .15s}
			.igov-btn:hover{background:rgba(255,255,255,.2)}
			.igov-btn.is-gold{background:linear-gradient(135deg,var(--gold2),var(--gold));color:var(--navy)!important;border-color:transparent}
			.igov-btn .dashicons{font-size:16px;width:16px;height:16px}
			.igov-ring{position:relative;z-index:1;width:150px;height:150px}
			.igov-ring svg{transform:rotate(-90deg)}
			.igov-ring-label{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center}
			.igov-ring-label b{font-size:30px;line-height:1;font-weight:800}
			.igov-ring-label span{margin-top:4px;font-size:11px;color:rgba(255,255,255,.7);letter-spacing:.08em;text-transform:uppercase}
			.igov-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:18px}
			@media(max-width:1200px){.igov-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
			.igov-card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:20px;box-shadow:0 1px 2px rgba(20,33,61,.04),0 10px 24px -18px rgba(20,33,61,.25)}
			.igov-kpi{display:flex;flex-direction:column;gap:10px}
			.igov-kpi-top{display:flex;align-items:center;justify-content:space-between}
			.igov-ico{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:#eef2ff;color:var(--blue)}
			.igov-ico.is-gold{background:#fbf3df;color:#a77d22}.igov-ico.is-green{background:#e8f7ee;color:var(--green)}.igov-ico.is-navy{background:#e9ecf6;color:var(--navy)}
			.igov-label{margin:0;color:var(--muted);font-size:12px;font-weight:600}
			.igov-value{margin:0;font-size:28px;font-weight:800;letter-spacing:-.02em}
			.igov-chip{display:inline-flex;align-items:center;gap:3px;padding:3px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#f1f3f8;color:var(--muted)}
			.igov-chip.is-up{background:#e8f7ee;color:var(--green)}.igov-chip.is-down{background:#fdecec;color:var(--red)}
			.igov-sub{margin:0;color:var(--muted);font-size:12px}
			.igov-bar{height:8px;border-radius:999px;background:#eef0f5;overflow:hidden}
			.igov-bar span{display:block;height:100%;border-radius:999px;background:var(--blue);transition:width .6s ease}
			.igov-bar .is-green{background:linear-gradient(90deg,#22c55e,#16a34a)}.igov-bar .is-gold{background:linear-gradient(90deg,var(--gold2),var(--gold))}.igov-bar .is-red{background:linear-gradient(90deg,#f87171,#dc2626)}.igov-bar .is-blue{background:linear-gradient(90deg,#4f7cff,var(--blue))}
			.igov-grid{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(0,1fr);gap:18px}
			@media(max-width:1200px){.igov-grid{grid-template-columns:1fr}}
			.igov-col{display:flex;flex-direction:column;gap:18px;min-width:0}
			.igov-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px}
			.igov-head h2{margin:0;font-size:15px;font-weight:700;color:var(--ink)}
			.igov-head a{font-size:12px;font-weight:600}
			.igov-chart{display:flex;align-items:flex-end;gap:4px;height:150px;padding-top:6px;border-bottom:1px solid var(--line)}
			.igov-chart i{flex:1;min-height:3px;border-radius:6px 6px 2px 2px;background:linear-gradient(180deg,#5b84ff,var(--navy2))}
			.igov-chart i.is-zero{background:#e6e9f2}
			.igov-chart i{position:relative;cursor:pointer;transition:background .2s,box-shadow .2s;outline:none}
			.igov-chart i:hover,.igov-chart i:focus-visible{background:linear-gradient(180deg,#2f5cff,#0f1b4c);box-shadow:0 0 0 2px #fff,0 0 0 4px #c9d6ff}
			.igov-chart i.is-zero:hover,.igov-chart i.is-zero:focus-visible{background:#cfd5e6}
			.igov-tip{position:absolute;left:50%;bottom:calc(100% + 10px);transform:translate(-50%,4px);min-width:max-content;padding:8px 11px;border-radius:10px;background:#0f1b4c;color:#fff;font-style:normal;text-align:center;box-shadow:0 10px 24px -8px rgba(15,27,76,.55);opacity:0;visibility:hidden;pointer-events:none;transition:opacity .15s,transform .2s cubic-bezier(.22,1,.36,1);z-index:5}
			.igov-tip::after{content:"";position:absolute;left:50%;top:100%;transform:translateX(-50%);border:6px solid transparent;border-top-color:#0f1b4c}
			.igov-tip b{display:block;font-size:14px;font-weight:700;line-height:1.2}
			.igov-tip small{display:block;margin-top:2px;font-size:11px;color:#c7d0ea;white-space:nowrap}
			.igov-chart i:hover .igov-tip,.igov-chart i:focus-visible .igov-tip{opacity:1;visibility:visible;transform:translate(-50%,0)}
			.igov-chart i:nth-child(-n+4) .igov-tip{left:0;transform:translate(0,4px)}
			.igov-chart i:nth-child(-n+4):hover .igov-tip,.igov-chart i:nth-child(-n+4):focus-visible .igov-tip{transform:none}
			.igov-chart i:nth-child(-n+4) .igov-tip::after{left:12px}
			.igov-chart i:nth-last-child(-n+4) .igov-tip{left:auto;right:0;transform:translate(0,4px)}
			.igov-chart i:nth-last-child(-n+4):hover .igov-tip,.igov-chart i:nth-last-child(-n+4):focus-visible .igov-tip{transform:none}
			.igov-chart i:nth-last-child(-n+4) .igov-tip::after{left:auto;right:6px;transform:none}
			.igov-chart-axis{display:flex;justify-content:space-between;margin-top:6px;color:var(--muted);font-size:11px}
			.igov-stats3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
			.igov-mini{padding:14px;border:1px solid var(--line);border-radius:14px;background:#fbfbfd}
			.igov-mini b{display:block;font-size:20px;margin:4px 0 8px}
			.igov-table{width:100%;border-collapse:collapse}
			.igov-table th{padding:0 8px 8px;color:var(--muted);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;text-align:left}
			.igov-table td{padding:10px 8px;border-top:1px solid var(--line);font-size:13px;vertical-align:middle}
			.igov-table td a{font-weight:600}
			.igov-date{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;width:44px;height:44px;border-radius:12px;background:#eef2ff;color:var(--blue);line-height:1}
			.igov-date b{font-size:16px}.igov-date span{font-size:9px;font-weight:700;text-transform:uppercase;margin-top:2px}
			.igov-pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#f1f3f8;color:var(--muted)}
			.igov-pill.is-paid{background:#e8f7ee;color:var(--green)}.igov-pill.is-refunded,.igov-pill.is-cancelled{background:#fdecec;color:var(--red)}.igov-pill.is-sold{background:#fdecec;color:var(--red)}
			.igov-setup-row{display:grid;grid-template-columns:minmax(0,1fr) 120px 42px;gap:12px;align-items:center;padding:10px 0;border-top:1px solid var(--line)}
			.igov-setup-row:first-of-type{border-top:0}
			.igov-setup-row a{font-weight:600;color:var(--ink)}
			.igov-setup-row small{display:block;margin-top:2px;color:var(--muted);font-size:11px}
			.igov-setup-row em{font-style:normal;font-weight:700;font-size:12px;text-align:right}
			.igov-check{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-top:1px solid var(--line);font-size:13px}
			.igov-check:first-of-type{border-top:0}
			.igov-check .dashicons{flex-shrink:0;margin-top:1px}
			.igov-check.is-done{color:var(--muted)}.igov-check.is-done .dashicons{color:var(--green)}
			.igov-check.is-todo .dashicons{color:#d39b1a}
			.igov-check a{color:var(--ink);font-weight:600}
			.igov-cat{display:grid;grid-template-columns:120px minmax(0,1fr) 24px;gap:10px;align-items:center;padding:6px 0;font-size:13px}
			.igov-cat em{font-style:normal;font-weight:700;text-align:right}
			.igov-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
			.igov-links a{display:flex;justify-content:space-between;align-items:center;padding:9px 12px;border:1px solid var(--line);border-radius:12px;color:var(--ink);font-size:13px;font-weight:600;background:#fbfbfd}
			.igov-links a:hover{border-color:#c9d3f5;background:#f5f8ff}
			.igov-links small{color:var(--muted);font-weight:500}
			.igov-empty{margin:0;padding:18px;border:1px dashed var(--line);border-radius:14px;text-align:center;color:var(--muted);font-size:13px}
			/* Phones & tablets */
			.igov,.igov *{box-sizing:border-box}
			.igov-hero>*,.igov-grid>*,.igov-kpis>*{min-width:0}
			@media(max-width:782px){
				.wrap.igov{margin-right:10px}
				.igov-hero{grid-template-columns:1fr!important;padding:22px 20px!important;gap:18px!important}
				.igov-hero h1{font-size:24px!important;line-height:1.2!important}
				.igov-ring{justify-self:start;transform:scale(.85);transform-origin:left center;margin:-10px 0}
				.igov-actions{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px!important}
				.igov-actions .igov-btn{justify-content:center;white-space:nowrap}
				.igov-actions .igov-btn:first-child{grid-column:1/-1}
				.igov-stats3{grid-template-columns:1fr!important}
				.igov-card{padding:16px!important}
			}
			@media(max-width:600px){
				.igov-kpis{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:10px!important}
				.igov-kpi{padding:14px!important}
				.igov-value{font-size:20px!important;overflow-wrap:anywhere}
				.igov-table thead{display:none}
				.igov-table,.igov-table tbody,.igov-table tr,.igov-table td{display:block;width:100%}
				.igov-table tr{padding:10px 0;border-bottom:1px solid var(--line)}
				.igov-table td{border:0!important;padding:2px 0!important;text-align:left!important}
				.igov-table td:empty{display:none}
				.igov-setup-row{grid-template-columns:1fr 70px 36px!important}
			}
		</style>
	<?php
}

function mdv_render_admin_overview_page() {
	global $wpdb;
	$bk   = $wpdb->prefix . 'mdv_bookings';
	$sym  = mdv_currency_symbol();
	$now  = current_time( 'timestamp' );
	$d30  = wp_date( 'Y-m-d 00:00:00', strtotime( '-29 days', $now ) );
	$d60  = wp_date( 'Y-m-d 00:00:00', strtotime( '-59 days', $now ) );

	$rev30   = floatval( $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total_amount),0) FROM $bk WHERE status='paid' AND created_at >= %s", $d30 ) ) );
	$revPrev = floatval( $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total_amount),0) FROM $bk WHERE status='paid' AND created_at >= %s AND created_at < %s", $d60, $d30 ) ) );
	$bk30    = intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $bk WHERE status='paid' AND created_at >= %s", $d30 ) ) );
	$bkPrev  = intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $bk WHERE status='paid' AND created_at >= %s AND created_at < %s", $d60, $d30 ) ) );
	$daily   = array();
	$dcount  = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) d, SUM(total_amount) t, COUNT(*) n FROM $bk WHERE status='paid' AND created_at >= %s GROUP BY DATE(created_at)", $d30 ), ARRAY_A ) as $r ) {
		$daily[ $r['d'] ]  = floatval( $r['t'] );
		$dcount[ $r['d'] ] = intval( $r['n'] );
	}
	$recent = (array) $wpdb->get_results( "SELECT * FROM $bk ORDER BY created_at DESC LIMIT 6", ARRAY_A );

	// Bookings per session (to compute seat fill).
	$booked_by_session = array();
	foreach ( (array) $wpdb->get_results( "SELECT course_id, session_label, SUM(participants) n FROM $bk WHERE status='paid' AND session_label <> '' GROUP BY course_id, session_label", ARRAY_A ) as $r ) {
		$booked_by_session[ $r['course_id'] . '|' . $r['session_label'] ] = intval( $r['n'] );
	}

	$courses   = get_posts( array( 'post_type' => 'hs_course', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
	$counts    = wp_count_posts( 'hs_course' );
	$upcoming  = array();
	$seats_left = 0;
	$seats_sold = 0;
	$setup     = array();
	foreach ( $courses as $c ) {
		$setup[ $c->ID ] = mdv_ov_course_setup( $c->ID );
		if ( 'pre_recorded' === get_post_meta( $c->ID, '_mdv_format', true ) ) {
			continue;
		}
		foreach ( (array) get_post_meta( $c->ID, '_mdv_sessions', true ) as $s ) {
			$ts = strtotime( $s['date'] ?? '' );
			if ( ! $ts || $ts < strtotime( 'today' ) || $ts > strtotime( '+60 days' ) ) {
				continue;
			}
			$left = max( 0, intval( $s['seats'] ?? 0 ) );
			$sold = $booked_by_session[ $c->ID . '|' . mdv_session_label( $s ) ] ?? 0;
			$seats_left += $left;
			$seats_sold += $sold;
			$upcoming[]  = array( 'ts' => $ts, 'course' => $c, 's' => $s, 'left' => $left, 'sold' => $sold );
		}
	}
	usort( $upcoming, function( $a, $b ) { return $a['ts'] <=> $b['ts']; } );
	$setup_avg = $setup ? intval( round( array_sum( wp_list_pluck( $setup, 'pct' ) ) / count( $setup ) ) ) : 0;
	uasort( $setup, function( $a, $b ) { return $a['pct'] <=> $b['pct']; } );

	$prog_rows  = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mdv_progress" ) );
	$prog_avg   = intval( round( floatval( $wpdb->get_var( "SELECT AVG(progress_percent) FROM {$wpdb->prefix}mdv_progress" ) ) ) );
	$passed     = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mdv_progress WHERE quiz_passed = 1" ) );
	$users      = count_users();
	$roles      = $users['avail_roles'] ?? array();
	$learners   = intval( $roles['subscriber'] ?? 0 ) + intval( $roles['mdv_employee'] ?? 0 );
	$businesses = intval( $roles['mdv_business_manager'] ?? 0 );

	$cat_terms = get_terms( array( 'taxonomy' => 'hs_course_category', 'hide_empty' => false, 'orderby' => 'count', 'order' => 'DESC' ) );
	$cat_max   = 1;
	if ( ! is_wp_error( $cat_terms ) ) {
		foreach ( $cat_terms as $t ) {
			$cat_max = max( $cat_max, intval( $t->count ) );
		}
	}

	$checks = function_exists( 'mdv_launch_checks' ) ? mdv_launch_checks() : array();
	$ready  = count( array_filter( $checks, function( $c ) { return $c[0]; } ) );
	$launch = $checks ? intval( round( $ready / count( $checks ) * 100 ) ) : 0;

	$trend = function( $now_v, $prev_v ) {
		if ( $prev_v <= 0 ) {
			return $now_v > 0 ? array( 'New', 'up' ) : array( '—', 'flat' );
		}
		$p = round( ( $now_v - $prev_v ) / $prev_v * 100 );
		return array( ( $p >= 0 ? '+' : '' ) . $p . '%', $p > 0 ? 'up' : ( $p < 0 ? 'down' : 'flat' ) );
	};
	$fill_pct = ( $seats_left + $seats_sold ) > 0 ? intval( round( $seats_sold / ( $seats_left + $seats_sold ) * 100 ) ) : 0;
	$user     = wp_get_current_user();
	$hour     = intval( wp_date( 'G' ) );
	$greet    = $hour < 12 ? __( 'Good morning', 'mdv-safety' ) : ( $hour < 18 ? __( 'Good afternoon', 'mdv-safety' ) : __( 'Good evening', 'mdv-safety' ) );

	// Revenue chart (30 bars).
	$days = array();
	$max  = 0;
	for ( $i = 29; $i >= 0; $i-- ) {
		$key    = wp_date( 'Y-m-d', strtotime( "-$i days", $now ) );
		$days[] = array( $key, $daily[ $key ] ?? 0, $dcount[ $key ] ?? 0 );
		$max    = max( $max, $daily[ $key ] ?? 0 );
	}

	$bar = function( $pct, $tone = 'blue' ) {
		$pct = max( 0, min( 100, intval( $pct ) ) );
		return '<div class="igov-bar"><span class="is-' . esc_attr( $tone ) . '" style="width:' . $pct . '%"></span></div>';
	};
	$tone_for = function( $pct ) {
		return $pct >= 80 ? 'green' : ( $pct >= 50 ? 'gold' : 'red' );
	};
	?>
	<div class="wrap igov">
		<hr class="wp-header-end" style="display:none">
		<?php mdv_igov_styles(); ?>

		<section class="igov-hero">
			<div>
				<p class="igov-kicker"><?php esc_html_e( 'I&G Training Academy', 'mdv-safety' ); ?></p>
				<h1><?php echo esc_html( $greet . ', ' . ( $user->first_name ?: $user->display_name ) ); ?></h1>
				<p><?php echo esc_html( sprintf( __( '%1$s · %2$d published courses · %3$d sessions in the next 60 days', 'mdv-safety' ), wp_date( 'l, j F Y' ), intval( $counts->publish ?? 0 ), count( $upcoming ) ) ); ?></p>
				<div class="igov-actions">
					<a class="igov-btn is-gold" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=hs_course' ) ); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e( 'Add course', 'mdv-safety' ); ?></a>
					<a class="igov-btn" href="<?php echo esc_url( admin_url( 'edit.php?post_type=hs_course' ) ); ?>"><span class="dashicons dashicons-welcome-learn-more"></span><?php esc_html_e( 'Courses', 'mdv-safety' ); ?></a>
					<a class="igov-btn" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=hs_course_category&post_type=hs_course' ) ); ?>"><span class="dashicons dashicons-category"></span><?php esc_html_e( 'Categories', 'mdv-safety' ); ?></a>
					<a class="igov-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-bookings' ) ); ?>"><span class="dashicons dashicons-tickets-alt"></span><?php esc_html_e( 'Bookings', 'mdv-safety' ); ?></a>
					<a class="igov-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-safety-settings' ) ); ?>"><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Settings', 'mdv-safety' ); ?></a>
					<a class="igov-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank"><span class="dashicons dashicons-external"></span><?php esc_html_e( 'View site', 'mdv-safety' ); ?></a>
				</div>
			</div>
			<a class="igov-ring" href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-launch-checklist' ) ); ?>" title="<?php esc_attr_e( 'Open launch checklist', 'mdv-safety' ); ?>" style="color:#fff;">
				<?php $circ = 2 * M_PI * 62; ?>
				<svg width="150" height="150" viewBox="0 0 150 150" aria-hidden="true">
					<circle cx="75" cy="75" r="62" fill="none" stroke="rgba(255,255,255,.14)" stroke-width="12"/>
					<circle cx="75" cy="75" r="62" fill="none" stroke="url(#igovGold)" stroke-width="12" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( $circ ); ?>" stroke-dashoffset="<?php echo esc_attr( $circ * ( 1 - $launch / 100 ) ); ?>"/>
					<defs><linearGradient id="igovGold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f1d892"/><stop offset="1" stop-color="#c9a24a"/></linearGradient></defs>
				</svg>
				<span class="igov-ring-label"><b><?php echo intval( $launch ); ?>%</b><span><?php esc_html_e( 'Launch ready', 'mdv-safety' ); ?></span></span>
			</a>
		</section>

		<div class="igov-kpis">
			<?php
			$kpis = array(
				array( 'money-alt', 'gold', __( 'Revenue · 30 days', 'mdv-safety' ), $sym . number_format_i18n( $rev30, 2 ), $trend( $rev30, $revPrev ), __( 'vs previous 30 days', 'mdv-safety' ), admin_url( 'admin.php?page=mdv-bookings' ) ),
				array( 'tickets-alt', 'blue', __( 'Bookings · 30 days', 'mdv-safety' ), number_format_i18n( $bk30 ), $trend( $bk30, $bkPrev ), __( 'vs previous 30 days', 'mdv-safety' ), admin_url( 'admin.php?page=mdv-bookings' ) ),
				array( 'groups', 'green', __( 'Learners', 'mdv-safety' ), number_format_i18n( $learners ), array( sprintf( __( '%d certified', 'mdv-safety' ), $passed ), $passed ? 'up' : 'flat' ), __( 'students & employees', 'mdv-safety' ), admin_url( 'users.php' ) ),
				array( 'building', 'navy', __( 'Business accounts', 'mdv-safety' ), number_format_i18n( $businesses ), array( __( 'Companies', 'mdv-safety' ), 'flat' ), __( 'managing team training', 'mdv-safety' ), admin_url( 'users.php?role=mdv_business_manager' ) ),
			);
			foreach ( $kpis as $k ) : ?>
				<a class="igov-card igov-kpi" href="<?php echo esc_url( $k[6] ); ?>" style="color:inherit;">
					<div class="igov-kpi-top"><span class="igov-ico is-<?php echo esc_attr( $k[1] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $k[0] ); ?>"></span></span><span class="igov-chip is-<?php echo esc_attr( $k[4][1] ); ?>"><?php echo esc_html( $k[4][0] ); ?></span></div>
					<div><p class="igov-label"><?php echo esc_html( $k[2] ); ?></p><p class="igov-value"><?php echo esc_html( $k[3] ); ?></p></div>
					<p class="igov-sub"><?php echo esc_html( $k[5] ); ?></p>
				</a>
			<?php endforeach; ?>
		</div>

		<div class="igov-grid">
			<div class="igov-col">
				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Revenue — last 30 days', 'mdv-safety' ); ?></h2><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=mdv-bookings&mdv_export_csv=1' ), 'mdv_export_accounting' ) ); ?>"><?php esc_html_e( 'Export CSV', 'mdv-safety' ); ?></a></div>
					<div class="igov-chart">
						<?php foreach ( $days as $d ) :
							$h = $max > 0 ? max( 3, round( $d[1] / $max * 100 ) ) : 3; ?>
							<i class="<?php echo $d[1] > 0 ? '' : 'is-zero'; ?>" tabindex="0" style="height:<?php echo intval( $h ); ?>%" aria-label="<?php echo esc_attr( wp_date( 'j M Y', strtotime( $d[0] ) ) . ': ' . $sym . number_format_i18n( $d[1], 2 ) ); ?>">
								<span class="igov-tip"><b><?php echo esc_html( $sym . number_format_i18n( $d[1], 2 ) ); ?></b><small><?php echo esc_html( wp_date( 'D, j M', strtotime( $d[0] ) ) . ' · ' . sprintf( _n( '%d booking', '%d bookings', $d[2], 'mdv-safety' ), $d[2] ) ); ?></small></span>
							</i>
						<?php endforeach; ?>
					</div>
					<div class="igov-chart-axis"><span><?php echo esc_html( wp_date( 'j M', strtotime( $days[0][0] ) ) ); ?></span><span><?php esc_html_e( 'Today', 'mdv-safety' ); ?></span></div>
				</div>

				<div class="igov-stats3">
					<div class="igov-card">
						<p class="igov-label"><?php esc_html_e( 'Course setup', 'mdv-safety' ); ?></p>
						<p class="igov-value" style="font-size:22px;margin:4px 0 10px;"><?php echo intval( $setup_avg ); ?>%</p>
						<?php echo $bar( $setup_avg, $tone_for( $setup_avg ) ); ?>
						<p class="igov-sub" style="margin-top:8px;"><?php esc_html_e( 'average across all courses', 'mdv-safety' ); ?></p>
					</div>
					<div class="igov-card">
						<p class="igov-label"><?php esc_html_e( 'Seats filled', 'mdv-safety' ); ?></p>
						<p class="igov-value" style="font-size:22px;margin:4px 0 10px;"><?php echo intval( $fill_pct ); ?>%</p>
						<?php echo $bar( $fill_pct, 'blue' ); ?>
						<p class="igov-sub" style="margin-top:8px;"><?php echo esc_html( sprintf( __( '%1$d booked · %2$d left (60 days)', 'mdv-safety' ), $seats_sold, $seats_left ) ); ?></p>
					</div>
					<div class="igov-card">
						<p class="igov-label"><?php esc_html_e( 'Learner progress', 'mdv-safety' ); ?></p>
						<p class="igov-value" style="font-size:22px;margin:4px 0 10px;"><?php echo intval( $prog_avg ); ?>%</p>
						<?php echo $bar( $prog_avg, 'green' ); ?>
						<p class="igov-sub" style="margin-top:8px;"><?php echo esc_html( sprintf( __( '%1$d enrolments · %2$d passed', 'mdv-safety' ), $prog_rows, $passed ) ); ?></p>
					</div>
				</div>

				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Upcoming sessions', 'mdv-safety' ); ?></h2><span class="igov-sub"><?php esc_html_e( 'Next 60 days', 'mdv-safety' ); ?></span></div>
					<?php if ( empty( $upcoming ) ) : ?>
						<p class="igov-empty"><?php esc_html_e( 'No sessions scheduled. Add dates on a course under "Session dates".', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<table class="igov-table">
							<thead><tr><th></th><th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Location', 'mdv-safety' ); ?></th><th style="width:170px;"><?php esc_html_e( 'Seats', 'mdv-safety' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( array_slice( $upcoming, 0, 8 ) as $u ) :
								$total = $u['left'] + $u['sold'];
								$pct   = $total ? round( $u['sold'] / $total * 100 ) : 0; ?>
								<tr>
									<td style="width:52px;"><span class="igov-date"><b><?php echo esc_html( wp_date( 'j', $u['ts'] ) ); ?></b><span><?php echo esc_html( wp_date( 'M', $u['ts'] ) ); ?></span></span></td>
									<td><a href="<?php echo esc_url( get_edit_post_link( $u['course']->ID ) ); ?>"><?php echo esc_html( $u['course']->post_title ); ?></a><br><span class="igov-sub"><?php echo esc_html( wp_date( 'l', $u['ts'] ) . ( ! empty( $u['s']['time'] ) ? ' · ' . $u['s']['time'] : '' ) ); ?></span></td>
									<td><?php echo esc_html( $u['s']['location'] ?? '' ); ?></td>
									<td>
										<?php if ( $u['left'] <= 0 ) : ?>
											<span class="igov-pill is-sold"><?php esc_html_e( 'Sold out', 'mdv-safety' ); ?></span>
										<?php else : ?>
											<div style="display:flex;justify-content:space-between;font-size:11px;color:var(--muted);margin-bottom:4px;"><span><?php echo esc_html( sprintf( __( '%d booked', 'mdv-safety' ), $u['sold'] ) ); ?></span><span><?php echo esc_html( sprintf( __( '%d left', 'mdv-safety' ), $u['left'] ) ); ?></span></div>
											<?php echo $bar( $pct, $pct >= 80 ? 'red' : 'blue' ); ?>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Recent bookings', 'mdv-safety' ); ?></h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-bookings' ) ); ?>"><?php esc_html_e( 'All bookings →', 'mdv-safety' ); ?></a></div>
					<?php if ( empty( $recent ) ) : ?>
						<p class="igov-empty"><?php esc_html_e( 'No bookings yet — they will appear here as soon as customers book.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<table class="igov-table">
							<thead><tr><th><?php esc_html_e( 'Customer', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Total', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Status', 'mdv-safety' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $recent as $r ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $r['customer_name'] ); ?></strong><br><span class="igov-sub"><?php echo esc_html( $r['receipt_number'] . ' · ' . mysql2date( 'j M', $r['created_at'] ) ); ?></span></td>
									<td><?php echo esc_html( $r['course_title'] ); ?></td>
									<td><strong><?php echo esc_html( ( mdv_allowed_currencies()[ $r['currency'] ?? 'EUR' ] ?? '€' ) . number_format_i18n( floatval( $r['total_amount'] ), 2 ) ); ?></strong></td>
									<td><span class="igov-pill is-<?php echo esc_attr( $r['status'] ); ?>"><?php echo esc_html( ucfirst( $r['status'] ) ); ?></span></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>

			<div class="igov-col">
				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Launch checklist', 'mdv-safety' ); ?></h2><span class="igov-chip is-<?php echo $launch >= 100 ? 'up' : 'flat'; ?>"><?php echo esc_html( sprintf( __( '%1$d of %2$d', 'mdv-safety' ), $ready, count( $checks ) ) ); ?></span></div>
					<?php echo $bar( $launch, $tone_for( $launch ) ); ?>
					<div style="margin-top:12px;">
						<?php
						$sorted = $checks;
						usort( $sorted, function( $a, $b ) { return intval( $a[0] ) <=> intval( $b[0] ); } );
						foreach ( $sorted as $c ) : ?>
							<div class="igov-check <?php echo $c[0] ? 'is-done' : 'is-todo'; ?>">
								<span class="dashicons <?php echo $c[0] ? 'dashicons-yes-alt' : 'dashicons-marker'; ?>"></span>
								<span><?php echo $c[0] ? esc_html( $c[1] ) : '<a href="' . esc_url( $c[3] ) . '">' . esc_html( $c[1] ) . '</a>'; ?></span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Course setup progress', 'mdv-safety' ); ?></h2><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=hs_course' ) ); ?>"><?php esc_html_e( 'All courses →', 'mdv-safety' ); ?></a></div>
					<?php if ( empty( $setup ) ) : ?>
						<p class="igov-empty"><?php esc_html_e( 'No courses yet.', 'mdv-safety' ); ?></p>
					<?php else :
						foreach ( $setup as $cid => $st ) : ?>
							<div class="igov-setup-row">
								<div><a href="<?php echo esc_url( get_edit_post_link( $cid ) ); ?>"><?php echo esc_html( get_the_title( $cid ) ); ?></a>
									<small><?php echo $st['missing'] ? esc_html( sprintf( __( 'Missing: %s', 'mdv-safety' ), implode( ', ', $st['missing'] ) ) ) : esc_html__( 'Ready', 'mdv-safety' ); ?></small></div>
								<?php echo $bar( $st['pct'], $tone_for( $st['pct'] ) ); ?>
								<em><?php echo intval( $st['pct'] ); ?>%</em>
							</div>
						<?php endforeach;
					endif; ?>
				</div>

				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Courses by category', 'mdv-safety' ); ?></h2><a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=hs_course_category&post_type=hs_course' ) ); ?>"><?php esc_html_e( 'Manage →', 'mdv-safety' ); ?></a></div>
					<?php if ( is_wp_error( $cat_terms ) || empty( $cat_terms ) ) : ?>
						<p class="igov-empty"><?php esc_html_e( 'No categories yet.', 'mdv-safety' ); ?></p>
					<?php else :
						foreach ( $cat_terms as $t ) : ?>
							<div class="igov-cat"><span><?php echo esc_html( html_entity_decode( $t->name ) ); ?></span><?php echo $bar( intval( $t->count ) / $cat_max * 100, 'gold' ); ?><em><?php echo intval( $t->count ); ?></em></div>
						<?php endforeach;
					endif; ?>
				</div>

				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Website pages', 'mdv-safety' ); ?></h2></div>
					<div class="igov-links">
						<?php foreach ( array( 'home' => __( 'Home', 'mdv-safety' ), 'courses' => __( 'Courses', 'mdv-safety' ), 'business-portal' => __( 'For Businesses', 'mdv-safety' ), 'about' => __( 'About', 'mdv-safety' ), 'contact' => __( 'Contact', 'mdv-safety' ), 'faqs' => __( 'FAQs', 'mdv-safety' ), 'how-it-works' => __( 'How it works', 'mdv-safety' ), 'login' => __( 'Login', 'mdv-safety' ), 'dashboard' => __( 'Student dashboard', 'mdv-safety' ), 'business' => __( 'Business dashboard', 'mdv-safety' ), 'admin-dashboard' => __( 'Admin dashboard', 'mdv-safety' ), 'privacy-policy' => __( 'Legal pages', 'mdv-safety' ) ) as $slug => $label ) :
							$page = 'courses' === $slug ? null : get_page_by_path( $slug );
							$url  = 'courses' === $slug ? ( get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' ) ) : ( $page ? get_permalink( $page ) : home_url( '/' . $slug . '/' ) ); ?>
							<a href="<?php echo esc_url( $url ); ?>" target="_blank"><?php echo esc_html( $label ); ?> <small>↗</small></a>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
	</div>
	<?php
}
