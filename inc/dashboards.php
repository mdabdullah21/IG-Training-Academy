<?php
/**
 * Account dashboards matching the Lovable design:
 *   [mdv_student_dashboard]   -> /dashboard/
 *   [mdv_employee_dashboard]  -> /employee/
 *   [mdv_business_dashboard]  -> /business/
 *   [mdv_admin_dashboard]     -> /admin-dashboard/
 * Plus role-based routing after login and legal pages.
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------------------
 * Data helpers
 * ------------------------------------------------------------------------- */

function mdv_dash_initials( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ) );
	$out   = '';
	foreach ( array_slice( array_filter( $parts ), 0, 2 ) as $p ) {
		$out .= mb_strtoupper( mb_substr( $p, 0, 1 ) );
	}
	return $out ?: 'IG';
}

function mdv_dash_first_name( $user ) {
	$first = get_user_meta( $user->ID, 'first_name', true );
	if ( $first ) {
		return $first;
	}
	$parts = preg_split( '/\s+/', trim( $user->display_name ) );
	return $parts[0] ?? $user->display_name;
}

function mdv_dash_format_label( $format ) {
	$labels = array(
		'face_to_face' => __( 'Face-to-Face', 'mdv-safety' ),
		'live_online'  => __( 'Live Online', 'mdv-safety' ),
		'pre_recorded' => __( 'Pre-Recorded', 'mdv-safety' ),
	);
	return $labels[ $format ] ?? $format;
}

function mdv_dash_thumb( $course_id ) {
	$url = get_the_post_thumbnail_url( $course_id, 'medium_large' );
	return $url ?: MDV_THEME_URI . '/assets/images/ig_recorded.jpg';
}

function mdv_dash_relative( $mysql_date ) {
	if ( empty( $mysql_date ) ) {
		return '';
	}
	$ts   = strtotime( get_gmt_from_date( $mysql_date ) . ' UTC' );
	$diff = time() - $ts;
	if ( $diff < DAY_IN_SECONDS ) {
		return __( 'Today', 'mdv-safety' );
	}
	if ( $diff < 2 * DAY_IN_SECONDS ) {
		return __( 'Yesterday', 'mdv-safety' );
	}
	if ( $diff < WEEK_IN_SECONDS ) {
		/* translators: %d: number of days */
		return sprintf( __( '%d days ago', 'mdv-safety' ), floor( $diff / DAY_IN_SECONDS ) );
	}
	if ( $diff < 2 * WEEK_IN_SECONDS ) {
		return __( 'Last week', 'mdv-safety' );
	}
	return mysql2date( 'j M', $mysql_date );
}

/**
 * Progress rows for a user keyed by course ID.
 */
function mdv_dash_progress_rows( $user_id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mdv_progress WHERE user_id = %d", $user_id ), ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[ intval( $r['course_id'] ) ] = $r;
	}
	return $out;
}

/**
 * Paid bookings for a user (by account or checkout email).
 */
function mdv_dash_bookings( $user ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare(
		"SELECT * FROM {$wpdb->prefix}mdv_bookings WHERE status = 'paid' AND ( user_id = %d OR customer_email = %s ) ORDER BY created_at DESC",
		$user->ID,
		$user->user_email
	), ARRAY_A );
}

/**
 * Course status used by the employee and business views.
 * Returns array( label, tone, percent ).
 */
function mdv_dash_course_status( $progress_row, $course_id ) {
	$pct    = $progress_row ? intval( $progress_row['progress_percent'] ) : 0;
	$passed = $progress_row ? intval( $progress_row['quiz_passed'] ) : 0;
	$quiz   = get_post_meta( $course_id, '_mdv_quiz', true );

	if ( $passed || ( $pct >= 100 && empty( $quiz ) ) ) {
		$valid_months = intval( apply_filters( 'mdv_certificate_valid_months', 36, $course_id ) );
		if ( $progress_row && $valid_months > 0 && strtotime( $progress_row['updated_at'] ) < strtotime( '-' . $valid_months . ' months' ) ) {
			return array( __( 'Expired', 'mdv-safety' ), 'danger', 100 );
		}
		return array( __( 'Completed', 'mdv-safety' ), 'success', 100 );
	}
	if ( $pct >= 100 ) {
		return array( __( 'Assessment Pending', 'mdv-safety' ), 'accent', $pct );
	}
	if ( $pct > 0 ) {
		return array( __( 'In Progress', 'mdv-safety' ), 'primary', $pct );
	}
	return array( __( 'Not Started', 'mdv-safety' ), 'muted', 0 );
}

/**
 * Parse the date part of a session label ("15 Nov 2026 09:00-16:00 | Room B").
 */
function mdv_dash_session_parts( $label ) {
	$parts    = array_map( 'trim', explode( '|', (string) $label, 2 ) );
	$when     = $parts[0] ?? '';
	$location = $parts[1] ?? '';
	$time     = '';
	if ( preg_match( '/^(\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4})\s*(.*)$/', $when, $m ) ) {
		$date = $m[1];
		$time = trim( $m[2] );
	} else {
		$date = $when;
	}
	$ts = strtotime( $date );
	return array(
		'ts'       => $ts ?: 0,
		'day'      => $ts ? wp_date( 'j', $ts ) : '—',
		'month'    => $ts ? wp_date( 'M', $ts ) : '',
		'time'     => $time,
		'location' => $location,
	);
}

/* ---------------------------------------------------------------------------
 * Shared layout pieces
 * ------------------------------------------------------------------------- */

function mdv_dash_login_required() {
	ob_start();
	?>
	<div class="ig-dash-wrap">
		<div class="mdv-container" style="padding-top:4rem;padding-bottom:4rem;">
			<div class="ig-card-surface" style="padding:1.75rem;max-width:32rem;margin:0 auto;text-align:center;">
				<h1 class="ig-dash-h1" style="font-size:1.5rem;"><?php esc_html_e( 'Please sign in', 'mdv-safety' ); ?></h1>
				<p class="ig-dash-empty" style="margin:0.5rem 0 1.25rem;"><?php esc_html_e( 'Sign in to see your training dashboard.', 'mdv-safety' ); ?></p>
				<a class="mdv-btn mdv-btn-primary" href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php esc_html_e( 'Login', 'mdv-safety' ); ?></a>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Sidebar. $items: array of array( key, label, icon, href? ). Items without href are tabs.
 */
function mdv_dash_sidebar( $user, $role_label, $items, $active = '' ) {
	ob_start();
	?>
	<aside class="ig-card-surface ig-dash-side">
		<div class="ig-dash-user">
			<div class="ig-dash-avatar"><?php echo esc_html( mdv_dash_initials( $user->display_name ) ); ?></div>
			<div style="min-width:0;">
				<p class="ig-dash-user-name"><?php echo esc_html( $user->display_name ); ?></p>
				<p class="ig-dash-user-role"><?php echo esc_html( $role_label ); ?></p>
			</div>
		</div>
		<nav class="ig-dash-nav" aria-label="<?php esc_attr_e( 'Dashboard', 'mdv-safety' ); ?>">
			<?php foreach ( $items as $i => $it ) :
				$is_active = ( $active ? $active === $it[0] : 0 === $i );
				if ( ! empty( $it[3] ) ) : ?>
					<a href="<?php echo esc_url( $it[3] ); ?>" class="<?php echo $is_active ? 'is-active' : ''; ?>"><?php echo mdv_icon( $it[2] ); ?><?php echo esc_html( $it[1] ); ?></a>
				<?php else : ?>
					<button type="button" data-dash-tab="<?php echo esc_attr( $it[0] ); ?>" class="<?php echo $is_active ? 'is-active' : ''; ?>"><?php echo mdv_icon( $it[2] ); ?><?php echo esc_html( $it[1] ); ?></button>
				<?php endif;
			endforeach; ?>
		</nav>
	</aside>
	<?php
	return ob_get_clean();
}

function mdv_dash_stat( $label, $value, $badge = '', $tone = 'primary' ) {
	$html  = '<div class="ig-card-surface ig-dash-stat">';
	$html .= '<p class="ig-dash-stat-label">' . esc_html( $label ) . '</p>';
	$html .= '<p class="ig-dash-stat-value">' . esc_html( $value ) . '</p>';
	if ( '' !== $badge ) {
		$html .= '<span class="ig-dash-badge is-tone-' . esc_attr( $tone ) . '">' . esc_html( $badge ) . '</span>';
	}
	return $html . '</div>';
}

function mdv_dash_bar( $pct, $success = false ) {
	$pct = max( 0, min( 100, intval( $pct ) ) );
	return '<div class="ig-dash-bar"><span class="' . ( $success ? 'is-success' : '' ) . '" style="width:' . $pct . '%;"></span></div>';
}

function mdv_dash_panel_open( $title, $tools = '' ) {
	return '<section class="ig-card-surface ig-dash-panel"><div class="ig-dash-panel-head"><h2>' . esc_html( $title ) . '</h2>' . ( $tools ? '<div style="min-width:0;justify-self:start;">' . $tools . '</div>' : '' ) . '</div>';
}

/* ---------------------------------------------------------------------------
 * Membership & results (shared by every role, and by the admin learner view)
 * ------------------------------------------------------------------------- */

function mdv_user_role_label( $user ) {
	$roles = (array) $user->roles;
	if ( user_can( $user, 'manage_options' ) ) {
		return __( 'Administrator', 'mdv-safety' );
	}
	if ( in_array( 'mdv_business_manager', $roles, true ) ) {
		return __( 'Business Manager', 'mdv-safety' );
	}
	if ( in_array( 'mdv_employee', $roles, true ) ) {
		return __( 'Employee', 'mdv-safety' );
	}
	if ( in_array( 'mdv_trainer', $roles, true ) ) {
		return __( 'Trainer / Mentor', 'mdv-safety' );
	}
	return __( 'Learner', 'mdv-safety' );
}

function mdv_user_company( $user ) {
	$company = get_user_meta( $user->ID, 'mdv_company_name', true );
	if ( ! $company ) {
		$mid     = intval( get_user_meta( $user->ID, 'mdv_manager_id', true ) );
		$company = $mid ? get_user_meta( $mid, 'mdv_company_name', true ) : '';
	}
	return $company;
}

/**
 * Every course a user is linked to (booked, assigned or started) with progress and marks.
 */
function mdv_user_learning_records( $user ) {
	$progress = mdv_dash_progress_rows( $user->ID );
	$bookings = mdv_dash_bookings( $user );
	$assigned = get_user_meta( $user->ID, 'mdv_assigned_courses', true );
	$due      = get_user_meta( $user->ID, 'mdv_course_due', true );
	$records  = array();

	foreach ( $bookings as $b ) {
		$cid = intval( $b['course_id'] );
		if ( ! isset( $records[ $cid ] ) ) {
			$records[ $cid ] = array( 'source' => __( 'Booked', 'mdv-safety' ), 'since' => $b['created_at'], 'session' => $b['session_label'] );
		}
	}
	foreach ( ( is_array( $assigned ) ? $assigned : array() ) as $cid ) {
		$cid = intval( $cid );
		if ( ! isset( $records[ $cid ] ) ) {
			$records[ $cid ] = array( 'source' => __( 'Assigned', 'mdv-safety' ), 'since' => '', 'session' => '' );
		}
	}
	foreach ( array_keys( $progress ) as $cid ) {
		if ( ! isset( $records[ $cid ] ) ) {
			$records[ $cid ] = array( 'source' => __( 'Enrolled', 'mdv-safety' ), 'since' => '', 'session' => '' );
		}
	}

	$out = array();
	foreach ( $records as $cid => $r ) {
		if ( 'hs_course' !== get_post_type( $cid ) ) {
			continue;
		}
		$row    = $progress[ $cid ] ?? null;
		$st     = mdv_dash_course_status( $row, $cid );
		$format = get_post_meta( $cid, '_mdv_format', true ) ?: 'face_to_face';
		$score  = ( $row && null !== $row['quiz_score'] && '' !== $row['quiz_score'] ) ? intval( $row['quiz_score'] ) : null;
		$out[]  = array(
			'id'       => $cid,
			'title'    => get_the_title( $cid ),
			'format'   => $format,
			'source'   => $r['source'],
			'session'  => $r['session'],
			'status'   => $st,
			'pct'      => 'success' === $st[1] ? 100 : $st[2],
			'score'    => $score,
			'passed'   => $row ? (bool) intval( $row['quiz_passed'] ) : false,
			'cert'     => $row['certificate_code'] ?? '',
			'updated'  => $row['updated_at'] ?? $r['since'],
			'due'      => is_array( $due ) && ! empty( $due[ $cid ] ) ? $due[ $cid ] : '',
		);
	}
	usort( $out, function( $a, $b ) { return strcmp( (string) $b['updated'], (string) $a['updated'] ); } );
	return $out;
}

function mdv_dash_membership_panel( $user, $records = null ) {
	$records   = null === $records ? mdv_user_learning_records( $user ) : $records;
	$company   = mdv_user_company( $user );
	$completed = count( array_filter( $records, function( $r ) { return 'success' === $r['status'][1]; } ) );
	$certs     = count( array_filter( $records, function( $r ) { return ! empty( $r['cert'] ); } ) );
	$avg       = $records ? intval( round( array_sum( wp_list_pluck( $records, 'pct' ) ) / count( $records ) ) ) : 0;
	$scores    = array_filter( wp_list_pluck( $records, 'score' ), function( $v ) { return null !== $v; } );
	$avg_score = $scores ? intval( round( array_sum( $scores ) / count( $scores ) ) ) : null;
	$is_mgr    = in_array( 'mdv_business_manager', (array) $user->roles, true );

	ob_start();
	?>
	<section class="ig-card-surface ig-dash-panel ig-member-card">
		<div class="ig-member-head">
			<div class="ig-dash-avatar" style="width:3.5rem;height:3.5rem;font-size:1.125rem;"><?php echo esc_html( mdv_dash_initials( $user->display_name ) ); ?></div>
			<div style="min-width:0;flex:1;">
				<p class="ig-member-name"><?php echo esc_html( $user->display_name ); ?></p>
				<p class="ig-member-meta"><?php echo esc_html( $user->user_email ); ?></p>
			</div>
			<span class="ig-dash-status is-tone-success"><?php esc_html_e( 'Active member', 'mdv-safety' ); ?></span>
		</div>
		<dl class="ig-member-grid">
			<div><dt><?php esc_html_e( 'Membership', 'mdv-safety' ); ?></dt><dd><?php echo esc_html( mdv_user_role_label( $user ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Member since', 'mdv-safety' ); ?></dt><dd><?php echo esc_html( mysql2date( 'j M Y', $user->user_registered ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Company', 'mdv-safety' ); ?></dt><dd><?php echo esc_html( $company ?: '—' ); ?></dd></div>
			<?php if ( $is_mgr ) :
				$team = count( get_users( array( 'meta_key' => 'mdv_manager_id', 'meta_value' => $user->ID, 'fields' => 'ID' ) ) ); ?>
				<div><dt><?php esc_html_e( 'Team members', 'mdv-safety' ); ?></dt><dd><?php echo intval( $team ); ?></dd></div>
			<?php else :
				$dept = get_user_meta( $user->ID, 'mdv_department', true ); ?>
				<div><dt><?php esc_html_e( 'Department', 'mdv-safety' ); ?></dt><dd><?php echo esc_html( $dept ?: '—' ); ?></dd></div>
			<?php endif; ?>
		</dl>
		<div class="ig-dash-stats" style="margin-top:1.25rem;">
			<?php
			echo mdv_dash_stat( __( 'Enrolled courses', 'mdv-safety' ), count( $records ) );
			echo mdv_dash_stat( __( 'Completed', 'mdv-safety' ), $completed, $certs ? sprintf( _n( '%d certificate', '%d certificates', $certs, 'mdv-safety' ), $certs ) : '', 'success' );
			echo mdv_dash_stat( __( 'Average progress', 'mdv-safety' ), $avg . '%' );
			echo mdv_dash_stat( __( 'Average quiz mark', 'mdv-safety' ), null === $avg_score ? '—' : $avg_score . '%', null === $avg_score ? '' : ( $avg_score >= 70 ? __( 'Passing', 'mdv-safety' ) : __( 'Below 70%', 'mdv-safety' ) ), null === $avg_score ? 'primary' : ( $avg_score >= 70 ? 'success' : 'warning' ) );
			?>
		</div>
		<div style="margin-top:1rem;"><?php echo mdv_dash_bar( $avg ); ?></div>
	</section>
	<?php
	return ob_get_clean();
}

function mdv_dash_results_panel( $records, $title = '' ) {
	$html = mdv_dash_panel_open( $title ?: __( 'My courses, progress & marks', 'mdv-safety' ) );
	if ( empty( $records ) ) {
		return $html . '<p class="ig-dash-empty">' . esc_html__( 'No courses yet.', 'mdv-safety' ) . '</p></section>';
	}
	$html .= '<div class="ig-dash-table-wrap"><table class="ig-dash-table"><thead><tr>';
	foreach ( array( __( 'Course', 'mdv-safety' ), __( 'Progress', 'mdv-safety' ), __( 'Quiz mark', 'mdv-safety' ), __( 'Result', 'mdv-safety' ), __( 'Certificate', 'mdv-safety' ), __( 'Last activity', 'mdv-safety' ) ) as $h ) {
		$html .= '<th>' . esc_html( $h ) . '</th>';
	}
	$html .= '</tr></thead><tbody>';
	foreach ( $records as $r ) {
		if ( null === $r['score'] ) {
			$result = '<span class="ig-dash-status is-tone-muted">' . esc_html__( 'Not taken', 'mdv-safety' ) . '</span>';
		} elseif ( $r['passed'] ) {
			$result = '<span class="ig-dash-status is-tone-success">' . esc_html__( 'Passed', 'mdv-safety' ) . '</span>';
		} else {
			$result = '<span class="ig-dash-status is-tone-danger">' . esc_html__( 'Not passed', 'mdv-safety' ) . '</span>';
		}
		$html .= '<tr>';
		$html .= '<td class="ig-dash-person"><b><a href="' . esc_url( get_permalink( $r['id'] ) ) . '" style="color:inherit;text-decoration:none;">' . esc_html( $r['title'] ) . '</a></b><span>' . esc_html( mdv_dash_format_label( $r['format'] ) . ' · ' . $r['source'] . ( $r['due'] ? ' · ' . sprintf( __( 'due %s', 'mdv-safety' ), mysql2date( 'j M Y', $r['due'] ) ) : '' ) ) . '</span></td>';
		$html .= '<td><div class="ig-dash-progress-cell" style="width:9rem;">' . mdv_dash_bar( $r['pct'], 'success' === $r['status'][1] ) . '<span style="font-size:0.75rem;">' . intval( $r['pct'] ) . '%</span></div><span class="ig-dash-status is-tone-' . esc_attr( $r['status'][1] ) . '" style="margin-top:0.35rem;">' . esc_html( $r['status'][0] ) . '</span></td>';
		$html .= '<td style="font-weight:700;font-variant-numeric:tabular-nums;">' . ( null === $r['score'] ? '—' : intval( $r['score'] ) . '%' ) . '</td>';
		$html .= '<td>' . $result . '</td>';
		$html .= '<td style="font-family:\'IBM Plex Mono\',monospace;font-size:0.78rem;">' . esc_html( $r['cert'] ?: '—' ) . '</td>';
		$html .= '<td style="font-size:0.8rem;color:var(--ig-muted-fg);">' . esc_html( $r['updated'] ? mdv_dash_relative( $r['updated'] ) : '—' ) . '</td>';
		$html .= '</tr>';
	}
	return $html . '</tbody></table></div></section>';
}

/* ---------------------------------------------------------------------------
 * Student dashboard
 * ------------------------------------------------------------------------- */

function mdv_render_student_dashboard() {
	if ( ! is_user_logged_in() ) {
		return mdv_dash_login_required();
	}
	$user     = mdv_dash_viewed_user( 'subscriber' );
	$progress = mdv_dash_progress_rows( $user->ID );
	$bookings = mdv_dash_bookings( $user );

	$course_ids = array();
	foreach ( $bookings as $b ) {
		$course_ids[] = intval( $b['course_id'] );
	}
	$assigned   = get_user_meta( $user->ID, 'mdv_assigned_courses', true );
	$course_ids = array_values( array_unique( array_merge( $course_ids, is_array( $assigned ) ? array_map( 'intval', $assigned ) : array(), array_keys( $progress ) ) ) );
	$course_ids = array_filter( $course_ids, function( $id ) { return 'hs_course' === get_post_type( $id ); } );

	$online     = array();
	$in_prog    = 0;
	$completed  = 0;
	$month_done = 0;
	$pct_sum    = 0;
	$resume     = null;
	foreach ( $course_ids as $cid ) {
		$format = get_post_meta( $cid, '_mdv_format', true ) ?: 'face_to_face';
		$row    = $progress[ $cid ] ?? null;
		$st     = mdv_dash_course_status( $row, $cid );
		$done   = 'success' === $st[1] || 'danger' === $st[1];
		if ( $done ) {
			$completed++;
			if ( $row && strtotime( $row['updated_at'] ) >= strtotime( wp_date( 'Y-m-01 00:00:00' ) ) ) {
				$month_done++;
			}
		} elseif ( $st[2] > 0 ) {
			$in_prog++;
		}
		if ( 'pre_recorded' === $format ) {
			$online[] = array( 'id' => $cid, 'row' => $row, 'status' => $st, 'done' => $done );
			$pct_sum += $st[2];
			if ( ! $done && $st[2] > 0 && ( ! $resume || strtotime( $row['updated_at'] ) > strtotime( $resume['row']['updated_at'] ) ) ) {
				$resume = array( 'id' => $cid, 'row' => $row, 'pct' => $st[2] );
			}
		}
	}
	usort( $online, function( $a, $b ) {
		return strtotime( $b['row']['updated_at'] ?? '1970-01-01' ) <=> strtotime( $a['row']['updated_at'] ?? '1970-01-01' );
	} );
	$overall = $online ? intval( round( $pct_sum / count( $online ) ) ) : 0;
	if ( ! $resume && $online && ! $online[0]['done'] ) {
		$resume = array( 'id' => $online[0]['id'], 'row' => $online[0]['row'], 'pct' => $online[0]['status'][2] );
	}

	// Upcoming face-to-face / live sessions from bookings.
	$upcoming = array();
	foreach ( $bookings as $b ) {
		if ( 'pre_recorded' === $b['course_format'] || '' === $b['session_label'] ) {
			continue;
		}
		$p = mdv_dash_session_parts( $b['session_label'] );
		if ( $p['ts'] && $p['ts'] < strtotime( 'today' ) ) {
			continue;
		}
		$upcoming[] = array( 'b' => $b, 'p' => $p );
	}
	usort( $upcoming, function( $a, $b ) { return $a['p']['ts'] <=> $b['p']['ts']; } );

	$certs = array();
	foreach ( $progress as $cid => $row ) {
		if ( intval( $row['quiz_passed'] ) && 'hs_course' === get_post_type( $cid ) ) {
			$certs[] = array( 'id' => $cid, 'row' => $row );
		}
	}

	$courses_url = get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' );

	ob_start();
	?>
	<div class="ig-dash-wrap" data-dash>
		<div class="mdv-container ig-dash-grid">
			<?php
			echo mdv_dash_sidebar( $user, __( 'Learner', 'mdv-safety' ), array(
				array( 'overview', __( 'Overview', 'mdv-safety' ), 'layout-dashboard' ),
				array( 'courses', __( 'My courses', 'mdv-safety' ), 'book-open' ),
				array( 'results', __( 'Progress & marks', 'mdv-safety' ), 'chart-column' ),
				array( 'upcoming', __( 'Upcoming', 'mdv-safety' ), 'calendar-days' ),
				array( 'history', __( 'History', 'mdv-safety' ), 'history' ),
				array( 'certificates', __( 'Certificates', 'mdv-safety' ), 'award' ),
				array( 'profile', __( 'Membership', 'mdv-safety' ), 'settings' ),
			) );
			?>
			<div class="ig-dash-main">
				<div class="ig-dash-panelset" data-dash-panel="overview">
					<div class="ig-dash-hero">
						<p class="ig-dash-hero-kicker"><?php esc_html_e( 'Welcome back', 'mdv-safety' ); ?></p>
						<h1>
							<?php
							/* translators: %s: first name */
							echo esc_html( sprintf( __( 'Hi %s, keep up the momentum.', 'mdv-safety' ), mdv_dash_first_name( $user ) ) );
							?>
						</h1>
						<p class="ig-dash-hero-sub">
							<?php
							if ( $resume ) {
								/* translators: 1: percent, 2: course title */
								echo esc_html( sprintf( __( "You're %1\$d%% through %2\$s.", 'mdv-safety' ), $resume['pct'], get_the_title( $resume['id'] ) ) );
							} else {
								esc_html_e( 'Browse our courses to start your next training.', 'mdv-safety' );
							}
							?>
						</p>
						<a class="mdv-btn mdv-btn-gold" href="<?php echo esc_url( $resume ? get_permalink( $resume['id'] ) : $courses_url ); ?>">
							<?php echo $resume ? esc_html__( 'Continue learning', 'mdv-safety' ) : esc_html__( 'Browse courses', 'mdv-safety' ); ?>
						</a>
					</div>

					<div class="ig-dash-stats">
						<?php
						echo mdv_dash_stat( __( 'Enrolled', 'mdv-safety' ), count( $course_ids ) );
						echo mdv_dash_stat( __( 'In progress', 'mdv-safety' ), $in_prog, $in_prog ? __( 'Active', 'mdv-safety' ) : '', 'primary' );
						/* translators: %d: courses completed this month */
						echo mdv_dash_stat( __( 'Completed', 'mdv-safety' ), $completed, $month_done ? sprintf( __( '+%d this month', 'mdv-safety' ), $month_done ) : '', 'success' );
						echo mdv_dash_stat( __( 'Overall progress', 'mdv-safety' ), $overall . '%' );
						?>
					</div>

					<?php echo mdv_dash_student_courses_panel( $online ); ?>
					<?php echo mdv_dash_student_upcoming_panel( $upcoming ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="courses" hidden>
					<?php echo mdv_dash_student_courses_panel( $online, 0 ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="upcoming" hidden>
					<?php echo mdv_dash_student_upcoming_panel( $upcoming ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="history" hidden>
					<?php echo mdv_dash_panel_open( __( 'Booking history', 'mdv-safety' ) ); ?>
					<?php if ( empty( $bookings ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'No bookings yet.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<div class="ig-dash-table-wrap">
							<table class="ig-dash-table">
								<thead><tr>
									<th><?php esc_html_e( 'Receipt', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Date', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Total', 'mdv-safety' ); ?></th>
								</tr></thead>
								<tbody>
								<?php foreach ( $bookings as $b ) :
									$sym = mdv_allowed_currencies()[ $b['currency'] ?? 'EUR' ] ?? '€'; ?>
									<tr>
										<td style="font-family:'IBM Plex Mono',monospace;font-size:0.8rem;"><?php echo esc_html( $b['receipt_number'] ); ?></td>
										<td class="ig-dash-person"><b><?php echo esc_html( $b['course_title'] ); ?></b><span><?php echo esc_html( $b['session_label'] ?: mdv_dash_format_label( $b['course_format'] ) ); ?></span></td>
										<td><?php echo esc_html( mysql2date( 'j M Y', $b['created_at'] ) ); ?></td>
										<td style="font-variant-numeric:tabular-nums;"><?php echo esc_html( $sym . number_format_i18n( floatval( $b['total_amount'] ), 2 ) ); ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="certificates" hidden>
					<?php echo mdv_dash_panel_open( __( 'Certificates', 'mdv-safety' ) ); ?>
					<?php if ( empty( $certs ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'Certificates appear here once you pass a course assessment.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<div class="ig-dash-list">
							<?php foreach ( $certs as $c ) : ?>
								<div class="ig-dash-row">
									<img class="ig-dash-thumb" src="<?php echo esc_url( mdv_dash_thumb( $c['id'] ) ); ?>" alt="">
									<div class="ig-dash-row-main">
										<p class="ig-dash-row-title"><?php echo esc_html( get_the_title( $c['id'] ) ); ?></p>
										<p class="ig-dash-row-meta"><?php echo esc_html( sprintf( __( 'Issued %s', 'mdv-safety' ), mysql2date( 'j M Y', $c['row']['updated_at'] ) ) ); ?></p>
									</div>
									<span class="ig-dash-status is-tone-success" style="font-family:'IBM Plex Mono',monospace;"><?php echo esc_html( $c['row']['certificate_code'] ); ?></span>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="results" hidden>
					<?php echo mdv_dash_results_panel( mdv_user_learning_records( $user ) ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="profile" hidden>
					<?php echo mdv_dash_membership_panel( $user ); ?>
					<?php echo mdv_dash_profile_panel( $user ); ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

function mdv_dash_student_courses_panel( $online, $limit = 3 ) {
	$list = $limit ? array_slice( $online, 0, $limit ) : $online;
	$html = mdv_dash_panel_open( __( 'My courses', 'mdv-safety' ) );
	if ( empty( $list ) ) {
		$html .= '<p class="ig-dash-empty">' . esc_html__( 'You have no online courses yet.', 'mdv-safety' ) . ' <a href="' . esc_url( get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' ) ) . '">' . esc_html__( 'Browse courses', 'mdv-safety' ) . '</a></p>';
		return $html . '</section>';
	}
	$html .= '<div class="ig-dash-courses">';
	foreach ( $list as $c ) {
		$pct  = $c['status'][2];
		$meta = $c['done'] && $c['row']
			/* translators: %s: date */
			? sprintf( __( 'Completed %s', 'mdv-safety' ), mysql2date( 'j M', $c['row']['updated_at'] ) )
			: ( $c['row'] ? mdv_dash_relative( $c['row']['updated_at'] ) : __( 'Not started', 'mdv-safety' ) );
		$html .= '<div class="ig-dash-course">';
		$html .= '<img src="' . esc_url( mdv_dash_thumb( $c['id'] ) ) . '" alt="" loading="lazy">';
		$html .= '<div class="ig-dash-course-body">';
		$html .= '<p class="ig-dash-course-format">' . esc_html( mdv_dash_format_label( 'pre_recorded' ) ) . '</p>';
		$html .= '<p class="ig-dash-course-title">' . esc_html( get_the_title( $c['id'] ) ) . '</p>';
		$html .= '<div style="margin-top:0.75rem;">' . mdv_dash_bar( $pct, $c['done'] ) . '<p class="ig-dash-course-meta"><span>' . intval( $pct ) . '%</span><span>' . esc_html( $meta ) . '</span></p></div>';
		$html .= $c['done']
			? '<a class="mdv-btn mdv-btn-outline ig-btn-sm" href="' . esc_url( get_permalink( $c['id'] ) ) . '">' . esc_html__( 'Review', 'mdv-safety' ) . '</a>'
			: '<a class="mdv-btn mdv-btn-primary ig-btn-sm" href="' . esc_url( get_permalink( $c['id'] ) ) . '">' . esc_html__( 'Continue learning', 'mdv-safety' ) . '</a>';
		$html .= '</div></div>';
	}
	return $html . '</div></section>';
}

function mdv_dash_student_upcoming_panel( $upcoming ) {
	$html = mdv_dash_panel_open( __( 'Upcoming sessions', 'mdv-safety' ) );
	if ( empty( $upcoming ) ) {
		return $html . '<p class="ig-dash-empty">' . esc_html__( 'No upcoming face-to-face or live sessions booked.', 'mdv-safety' ) . '</p></section>';
	}
	$html .= '<div class="ig-dash-list">';
	foreach ( $upcoming as $u ) {
		$b    = $u['b'];
		$p    = $u['p'];
		$meta = trim( $p['time'] . ( $p['time'] && $p['location'] ? ' · ' : '' ) . $p['location'] );
		$html .= '<div class="ig-dash-row">';
		$html .= '<div class="ig-dash-datebox"><b>' . esc_html( $p['day'] ) . '</b><span>' . esc_html( $p['month'] ) . '</span></div>';
		$html .= '<div class="ig-dash-row-main"><p class="ig-dash-row-title" style="font-weight:700;">' . esc_html( $b['course_title'] ) . '</p>';
		$html .= '<p class="ig-dash-row-meta">' . mdv_icon( 'map-pin' ) . '<span>' . esc_html( $meta ) . '</span></p></div>';
		$html .= '<span class="ig-dash-status is-tone-accent">' . esc_html( mdv_dash_format_label( $b['course_format'] ) ) . '</span>';
		$html .= '</div>';
	}
	return $html . '</div></section>';
}

function mdv_dash_profile_panel( $user ) {
	ob_start();
	echo mdv_dash_panel_open( __( 'Profile', 'mdv-safety' ) );
	?>
	<div class="ig-profile">
		<div class="ig-profile-who">
			<span class="ig-dash-avatar"><?php echo esc_html( mdv_dash_initials( $user->display_name ) ); ?></span>
			<div class="ig-profile-text">
				<p class="ig-profile-name"><?php echo esc_html( $user->display_name ); ?></p>
				<p class="ig-profile-mail"><?php echo mdv_icon( 'mail' ); ?><span><?php echo esc_html( $user->user_email ); ?></span></p>
			</div>
		</div>
		<div class="ig-profile-actions">
			<a class="mdv-btn mdv-btn-outline ig-btn-sm" href="<?php echo esc_url( wp_lostpassword_url( get_permalink() ) ); ?>"><?php esc_html_e( 'Change password', 'mdv-safety' ); ?></a>
			<a class="mdv-btn mdv-btn-outline ig-btn-sm" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign out', 'mdv-safety' ); ?></a>
		</div>
	</div>
	</section>
	<?php
	return ob_get_clean();
}

/* ---------------------------------------------------------------------------
 * Employee dashboard
 * ------------------------------------------------------------------------- */

function mdv_render_employee_dashboard() {
	if ( ! is_user_logged_in() ) {
		return mdv_dash_login_required();
	}
	$user       = mdv_dash_viewed_user( 'mdv_employee' );
	$manager_id = intval( get_user_meta( $user->ID, 'mdv_manager_id', true ) );
	$company    = $manager_id ? get_user_meta( $manager_id, 'mdv_company_name', true ) : '';
	$company    = $company ?: __( 'your company', 'mdv-safety' );
	$assigned   = get_user_meta( $user->ID, 'mdv_assigned_courses', true );
	$assigned   = is_array( $assigned ) ? array_filter( array_map( 'intval', $assigned ), function( $id ) { return 'hs_course' === get_post_type( $id ); } ) : array();
	$due        = get_user_meta( $user->ID, 'mdv_course_due', true );
	$due        = is_array( $due ) ? $due : array();
	$progress   = mdv_dash_progress_rows( $user->ID );
	$bookings   = mdv_dash_bookings( $user );

	$items      = array();
	$required   = 0;
	$done_count = 0;
	$next_due   = 0;
	$resume     = 0;
	foreach ( $assigned as $cid ) {
		$st   = mdv_dash_course_status( $progress[ $cid ] ?? null, $cid );
		$done = 'success' === $st[1];
		$dts  = ! empty( $due[ $cid ] ) ? strtotime( $due[ $cid ] ) : 0;
		if ( $done ) {
			$done_count++;
		} else {
			$required++;
			if ( $dts && ( ! $next_due || $dts < $next_due ) ) {
				$next_due = $dts;
			}
			if ( ! $resume ) {
				$resume = $cid;
			}
		}
		$items[] = array( 'id' => $cid, 'st' => $st, 'done' => $done, 'due' => $dts );
	}
	usort( $items, function( $a, $b ) {
		if ( $a['done'] !== $b['done'] ) {
			return $a['done'] ? 1 : -1;
		}
		return ( $a['due'] ?: PHP_INT_MAX ) <=> ( $b['due'] ?: PHP_INT_MAX );
	} );

	$sessions = array();
	foreach ( $bookings as $b ) {
		if ( 'pre_recorded' !== $b['course_format'] && '' !== $b['session_label'] ) {
			$sessions[] = array( 'b' => $b, 'p' => mdv_dash_session_parts( $b['session_label'] ) );
		}
	}

	ob_start();
	?>
	<div class="ig-dash-wrap" data-dash>
		<div class="mdv-container ig-dash-grid">
			<?php
			/* translators: %s: company name */
			echo mdv_dash_sidebar( $user, sprintf( __( 'Employee · %s', 'mdv-safety' ), $company ), array(
				array( 'training', __( 'My training', 'mdv-safety' ), 'layout-dashboard' ),
				array( 'results', __( 'Progress & marks', 'mdv-safety' ), 'chart-column' ),
				array( 'sessions', __( 'Sessions', 'mdv-safety' ), 'calendar-days' ),
				array( 'completed', __( 'Completed', 'mdv-safety' ), 'circle-check' ),
				array( 'membership', __( 'Membership', 'mdv-safety' ), 'settings' ),
			) );
			?>
			<div class="ig-dash-main">
				<div class="ig-dash-panelset" data-dash-panel="training">
					<div class="ig-dash-hero is-row">
						<div>
							<p class="ig-dash-hero-kicker"><?php echo esc_html( sprintf( __( 'Assigned by %s', 'mdv-safety' ), $company ) ); ?></p>
							<h1>
								<?php
								echo esc_html( $required
									/* translators: %d: number of courses */
									? sprintf( _n( '%d required course to complete', '%d required courses to complete', $required, 'mdv-safety' ), $required )
									: __( 'All assigned training complete', 'mdv-safety' ) );
								?>
							</h1>
						</div>
						<?php if ( $resume ) : ?>
							<a class="mdv-btn mdv-btn-gold" href="<?php echo esc_url( get_permalink( $resume ) ); ?>"><?php echo mdv_icon( 'book-open' ); ?><?php esc_html_e( 'Continue Training', 'mdv-safety' ); ?></a>
						<?php endif; ?>
					</div>

					<div class="ig-dash-stats is-3">
						<?php
						echo mdv_dash_stat( __( 'Assigned', 'mdv-safety' ), count( $assigned ) );
						/* translators: %s: date */
						echo mdv_dash_stat( __( 'Required', 'mdv-safety' ), $required, $next_due ? sprintf( __( 'Next due %s', 'mdv-safety' ), wp_date( 'j M', $next_due ) ) : '', 'warning' );
						echo mdv_dash_stat( __( 'Completed', 'mdv-safety' ), $done_count );
						?>
					</div>

					<?php echo mdv_dash_employee_courses_panel( __( 'Assigned courses', 'mdv-safety' ), $items ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="sessions" hidden>
					<?php echo mdv_dash_student_upcoming_panel( $sessions ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="completed" hidden>
					<?php echo mdv_dash_employee_courses_panel( __( 'Completed', 'mdv-safety' ), array_values( array_filter( $items, function( $i ) { return $i['done']; } ) ) ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="results" hidden>
					<?php echo mdv_dash_results_panel( mdv_user_learning_records( $user ) ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="membership" hidden>
					<?php echo mdv_dash_membership_panel( $user ); ?>
					<?php echo mdv_dash_profile_panel( $user ); ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

function mdv_dash_employee_courses_panel( $title, $items ) {
	$html = mdv_dash_panel_open( $title );
	if ( empty( $items ) ) {
		return $html . '<p class="ig-dash-empty">' . esc_html__( 'No courses here yet.', 'mdv-safety' ) . '</p></section>';
	}
	$html .= '<div class="ig-dash-list">';
	foreach ( $items as $i ) {
		$html .= '<div class="ig-dash-row">';
		$html .= '<img class="ig-dash-thumb" src="' . esc_url( mdv_dash_thumb( $i['id'] ) ) . '" alt="">';
		$html .= '<div class="ig-dash-row-main"><p class="ig-dash-row-title">' . esc_html( get_the_title( $i['id'] ) ) . ' ';
		if ( ! $i['done'] ) {
			$html .= '<span class="ig-dash-required">' . esc_html__( 'Required', 'mdv-safety' ) . '</span>';
		}
		/* translators: %s: due date */
		$html .= '</p><p class="ig-dash-row-meta">' . esc_html( sprintf( __( 'Due %s', 'mdv-safety' ), $i['due'] ? wp_date( 'j M Y', $i['due'] ) : '—' ) ) . '</p></div>';
		$html .= '<div class="ig-dash-w32">' . mdv_dash_bar( $i['st'][2], 'success' === $i['st'][1] ) . '</div>';
		$html .= '<span class="ig-dash-status is-tone-' . esc_attr( $i['st'][1] ) . '">' . esc_html( $i['st'][0] ) . '</span>';
		$html .= '<a class="mdv-btn mdv-btn-outline ig-btn-sm" href="' . esc_url( get_permalink( $i['id'] ) ) . '">' . ( $i['done'] ? esc_html__( 'Review', 'mdv-safety' ) : esc_html__( 'Open', 'mdv-safety' ) ) . '</a>';
		$html .= '</div>';
	}
	return $html . '</div></section>';
}

/* ---------------------------------------------------------------------------
 * Business manager dashboard
 * ------------------------------------------------------------------------- */

function mdv_render_business_dashboard() {
	if ( ! is_user_logged_in() ) {
		return mdv_dash_login_required();
	}
	if ( ! mdv_current_user_can_manage_business() ) {
		ob_start();
		?>
		<div class="ig-dash-wrap"><div class="mdv-container" style="padding-top:4rem;padding-bottom:4rem;">
			<div class="ig-card-surface" style="padding:1.75rem;max-width:32rem;margin:0 auto;text-align:center;">
				<h1 class="ig-dash-h1" style="font-size:1.5rem;"><?php esc_html_e( 'This area is for Business Managers', 'mdv-safety' ); ?></h1>
				<p class="ig-dash-empty" style="margin:0.5rem 0 1.25rem;"><?php esc_html_e( 'Your account is a learner account.', 'mdv-safety' ); ?></p>
				<a class="mdv-btn mdv-btn-primary" href="<?php echo esc_url( mdv_account_url_for_user( wp_get_current_user() ) ); ?>"><?php esc_html_e( 'Go to my dashboard', 'mdv-safety' ); ?></a>
			</div>
		</div></div>
		<?php
		return ob_get_clean();
	}

	global $wpdb;
	$user      = mdv_dash_viewed_user( 'mdv_business_manager' );
	$company   = get_user_meta( $user->ID, 'mdv_company_name', true ) ?: __( 'Your company', 'mdv-safety' );
	$employees = get_users( array( 'meta_key' => 'mdv_manager_id', 'meta_value' => $user->ID, 'orderby' => 'display_name' ) );
	$courses   = get_posts( array( 'post_type' => 'hs_course', 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) );

	$rows           = array();
	$active_courses = array();
	$cats           = array();
	$done_quarter   = 0;
	$in_progress    = 0;
	$attention      = 0;
	$dept_totals    = array();
	$q_start        = strtotime( wp_date( 'Y' ) . '-' . str_pad( (string) ( floor( ( intval( wp_date( 'n' ) ) - 1 ) / 3 ) * 3 + 1 ), 2, '0', STR_PAD_LEFT ) . '-01' );

	foreach ( $employees as $emp ) {
		$assigned = get_user_meta( $emp->ID, 'mdv_assigned_courses', true );
		$assigned = is_array( $assigned ) ? array_map( 'intval', $assigned ) : array();
		$latest   = intval( get_user_meta( $emp->ID, 'mdv_assigned_course_id', true ) ) ?: ( $assigned ? end( $assigned ) : 0 );
		$prog     = mdv_dash_progress_rows( $emp->ID );
		$dept     = get_user_meta( $emp->ID, 'mdv_department', true ) ?: __( 'General', 'mdv-safety' );

		foreach ( $assigned as $cid ) {
			if ( 'hs_course' !== get_post_type( $cid ) ) {
				continue;
			}
			$active_courses[ $cid ] = true;
			$cat                    = mdv_course_category_label( $cid );
			if ( $cat ) {
				$cats[ strtolower( $cat ) ] = true;
			}
			$st = mdv_dash_course_status( $prog[ $cid ] ?? null, $cid );
			$dept_totals[ $dept ]['sum']   = ( $dept_totals[ $dept ]['sum'] ?? 0 ) + ( 'success' === $st[1] ? 100 : $st[2] );
			$dept_totals[ $dept ]['count'] = ( $dept_totals[ $dept ]['count'] ?? 0 ) + 1;
			if ( 'success' === $st[1] && isset( $prog[ $cid ] ) && strtotime( $prog[ $cid ]['updated_at'] ) >= $q_start ) {
				$done_quarter++;
			} elseif ( 'primary' === $st[1] || 'accent' === $st[1] ) {
				$in_progress++;
			} elseif ( 'muted' === $st[1] || 'danger' === $st[1] ) {
				$attention++;
			}
		}

		$st     = $latest ? mdv_dash_course_status( $prog[ $latest ] ?? null, $latest ) : array( __( 'Not Assigned', 'mdv-safety' ), 'muted', 0 );
		$rows[] = array( 'emp' => $emp, 'dept' => $dept, 'course' => $latest, 'st' => $st );
	}

	// Upcoming sessions booked by this manager.
	$sessions = array();
	$bookings = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mdv_bookings WHERE status = 'paid' AND ( user_id = %d OR customer_email = %s ) ORDER BY created_at DESC", $user->ID, $user->user_email ), ARRAY_A );
	foreach ( $bookings as $b ) {
		if ( 'pre_recorded' === $b['course_format'] || '' === $b['session_label'] ) {
			continue;
		}
		$p = mdv_dash_session_parts( $b['session_label'] );
		if ( ! $p['ts'] || $p['ts'] >= strtotime( 'today' ) ) {
			$sessions[] = array( 'b' => $b, 'p' => $p );
		}
	}
	usort( $sessions, function( $a, $b ) { return $a['p']['ts'] <=> $b['p']['ts']; } );
	$next_session = $sessions && $sessions[0]['p']['ts'] ? wp_date( 'j M', $sessions[0]['p']['ts'] ) : '';

	ob_start();
	?>
	<div class="ig-dash-wrap" data-dash>
		<div class="mdv-container ig-dash-grid">
			<?php
			/* translators: %s: company name */
			echo mdv_dash_sidebar( $user, sprintf( __( 'Business manager · %s', 'mdv-safety' ), $company ), array(
				array( 'overview', __( 'Overview', 'mdv-safety' ), 'layout-dashboard' ),
				array( 'employees', __( 'Employees', 'mdv-safety' ), 'users' ),
				array( 'assign', __( 'Assign training', 'mdv-safety' ), 'clipboard-list' ),
				array( 'progress', __( 'Progress', 'mdv-safety' ), 'chart-column' ),
				array( 'billing', __( 'Billing', 'mdv-safety' ), 'credit-card' ),
				array( 'membership', __( 'Membership', 'mdv-safety' ), 'settings' ),
			) );
			?>
			<div class="ig-dash-main">
				<div class="ig-dash-panelset" data-dash-panel="overview">
					<h1 class="ig-dash-h1"><?php esc_html_e( 'Team training overview', 'mdv-safety' ); ?></h1>
					<div class="ig-dash-stats is-3">
						<?php
						echo mdv_dash_stat( __( 'Total employees', 'mdv-safety' ), count( $employees ) );
						/* translators: %d: number of categories */
						echo mdv_dash_stat( __( 'Active courses', 'mdv-safety' ), count( $active_courses ), $cats ? sprintf( _n( 'Across %d category', 'Across %d categories', count( $cats ), 'mdv-safety' ), count( $cats ) ) : '', 'primary' );
						echo mdv_dash_stat( __( 'Completed training', 'mdv-safety' ), $done_quarter, __( 'This quarter', 'mdv-safety' ), 'success' );
						echo mdv_dash_stat( __( 'In progress', 'mdv-safety' ), $in_progress );
						/* translators: %s: date */
						echo mdv_dash_stat( __( 'Upcoming sessions', 'mdv-safety' ), count( $sessions ), $next_session ? sprintf( __( 'Next: %s', 'mdv-safety' ), $next_session ) : '', 'accent' );
						echo mdv_dash_stat( __( 'Need attention', 'mdv-safety' ), $attention, $attention ? __( 'Expired or not started', 'mdv-safety' ) : '', 'warning' );
						?>
					</div>
					<?php echo mdv_dash_department_panel( $dept_totals ); ?>
					<?php echo mdv_dash_employees_panel( $rows, $courses ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="employees" hidden>
					<?php echo mdv_dash_employees_panel( $rows, $courses, true ); ?>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="assign" hidden>
					<?php echo mdv_dash_panel_open( __( 'Assign training', 'mdv-safety' ) ); ?>
					<?php if ( empty( $employees ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'Add an employee first, then assign courses here.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<form class="ig-dash-form is-3" onsubmit="return window.mdvDashAssign(event, this)">
							<label class="mdv-label"><?php esc_html_e( 'Employee', 'mdv-safety' ); ?>
								<select name="employee_id" class="mdv-input" required>
									<?php foreach ( $employees as $emp ) : ?>
										<option value="<?php echo intval( $emp->ID ); ?>"><?php echo esc_html( $emp->display_name ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="mdv-label"><?php esc_html_e( 'Course', 'mdv-safety' ); ?>
								<select name="course_id" class="mdv-input" required>
									<?php foreach ( $courses as $c ) : ?>
										<option value="<?php echo intval( $c->ID ); ?>"><?php echo esc_html( $c->post_title ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="mdv-label"><?php esc_html_e( 'Due date (optional)', 'mdv-safety' ); ?>
								<input type="date" name="due_date" class="mdv-input">
							</label>
							<button type="submit" class="mdv-btn mdv-btn-primary"><?php esc_html_e( 'Assign', 'mdv-safety' ); ?></button>
						</form>
						<p class="ig-dash-msg" data-dash-msg hidden></p>
					<?php endif; ?>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="progress" hidden>
					<?php echo mdv_dash_panel_open( __( 'Progress by employee', 'mdv-safety' ) ); ?>
					<?php if ( empty( $employees ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'No employees yet.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<div class="ig-dash-table-wrap">
							<table class="ig-dash-table">
								<thead><tr>
									<th><?php esc_html_e( 'Employee', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Status', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Score', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Certificate', 'mdv-safety' ); ?></th>
								</tr></thead>
								<tbody>
								<?php foreach ( $employees as $emp ) :
									$assigned_multi = get_user_meta( $emp->ID, 'mdv_assigned_courses', true );
									$assigned_one   = intval( get_user_meta( $emp->ID, 'mdv_assigned_course_id', true ) );
									$prog           = mdv_dash_progress_rows( $emp->ID );
									$course_ids     = array_values( array_unique( array_filter( array_merge(
										is_array( $assigned_multi ) ? array_map( 'intval', $assigned_multi ) : array(),
										$assigned_one ? array( $assigned_one ) : array(),
										array_map( 'intval', array_keys( $prog ) )
									) ) ) );
									$course_ids     = array_values( array_filter( $course_ids, function( $cid ) {
										return 'hs_course' === get_post_type( $cid );
									} ) );

									if ( empty( $course_ids ) ) : ?>
										<tr>
											<td class="ig-dash-person"><b><?php echo esc_html( $emp->display_name ); ?></b><span><?php echo esc_html( $emp->user_email ); ?></span></td>
											<td><span style="color:var(--ig-muted-fg);"><?php esc_html_e( 'Not assigned yet', 'mdv-safety' ); ?></span></td>
											<td><span class="ig-dash-status is-tone-muted"><?php esc_html_e( 'Pending', 'mdv-safety' ); ?></span></td>
											<td>—</td>
											<td>—</td>
										</tr>
									<?php else :
										foreach ( $course_ids as $cid ) :
											$row = $prog[ intval( $cid ) ] ?? null;
											$st  = mdv_dash_course_status( $row, $cid ); ?>
											<tr>
												<td class="ig-dash-person"><b><?php echo esc_html( $emp->display_name ); ?></b><span><?php echo esc_html( $emp->user_email ); ?></span></td>
												<td><?php echo esc_html( get_the_title( $cid ) ); ?></td>
												<td><span class="ig-dash-status is-tone-<?php echo esc_attr( $st[1] ); ?>"><?php echo esc_html( $st[0] ); ?></span></td>
												<td><?php echo $row && null !== $row['quiz_score'] ? intval( $row['quiz_score'] ) . '%' : '—'; ?></td>
												<td style="font-family:'IBM Plex Mono',monospace;font-size:0.78rem;"><?php echo esc_html( ( $row['certificate_code'] ?? '' ) ?: '—' ); ?></td>
											</tr>
										<?php endforeach;
									endif;
								endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="billing" hidden>
					<?php
					$stripe_pk      = get_option( 'mdv_stripe_publishable_key', '' );
					$stripe_ready   = ! empty( $stripe_pk ) && ! empty( get_option( 'mdv_stripe_secret_key', '' ) );
					$billing_email  = $user->user_email;
					?>
					<?php echo mdv_dash_panel_open( __( 'Payment methods & Stripe billing', 'mdv-safety' ) ); ?>
						<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:1rem;">
							<div>
								<p style="margin:0 0 0.25rem;font-weight:700;color:var(--ig-navy);">
									<?php echo $stripe_ready ? esc_html__( 'Stripe Card & Google Pay Active', 'mdv-safety' ) : esc_html__( 'Stripe Checkout (Sandbox / Ready for Keys)', 'mdv-safety' ); ?>
								</p>
								<p style="margin:0;font-size:0.85rem;color:var(--ig-muted-fg);">
									<?php
									/* translators: 1: billing email, 2: currency */
									printf( esc_html__( 'Receipts and VAT invoices are sent automatically to %1$s (%2$s).', 'mdv-safety' ), esc_html( $billing_email ), esc_html( mdv_get_currency() ) );
									?>
								</p>
							</div>
							<a href="<?php echo esc_url( get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' ) ); ?>" class="mdv-btn mdv-btn-primary" style="font-size:0.85rem;">
								<?php esc_html_e( 'Book & Pay for Team', 'mdv-safety' ); ?>
							</a>
						</div>
					</section>

					<?php echo mdv_dash_panel_open( __( 'Past invoices & fiscal receipts', 'mdv-safety' ) ); ?>
					<?php if ( empty( $bookings ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'No bookings yet.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<div class="ig-dash-table-wrap">
							<table class="ig-dash-table">
								<thead><tr>
									<th><?php esc_html_e( 'Receipt', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Participants', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Date', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Total', 'mdv-safety' ); ?></th>
									<th><?php esc_html_e( 'Invoice', 'mdv-safety' ); ?></th>
								</tr></thead>
								<tbody>
								<?php foreach ( $bookings as $b ) :
									$sym = mdv_allowed_currencies()[ $b['currency'] ?? 'EUR' ] ?? '€'; ?>
									<tr>
										<td style="font-family:'IBM Plex Mono',monospace;font-size:0.8rem;"><?php echo esc_html( $b['receipt_number'] ); ?></td>
										<td><?php echo esc_html( $b['course_title'] ); ?></td>
										<td><?php echo intval( $b['participants'] ); ?></td>
										<td><?php echo esc_html( mysql2date( 'j M Y', $b['created_at'] ) ); ?></td>
										<td style="font-variant-numeric:tabular-nums;"><?php echo esc_html( $sym . number_format_i18n( floatval( $b['total_amount'] ), 2 ) ); ?></td>
										<td>
											<button type="button" class="mdv-btn mdv-btn-outline" style="padding:0.35rem 0.75rem;font-size:0.75rem;" onclick="window.print()">
												<?php esc_html_e( 'Print / PDF', 'mdv-safety' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="membership" hidden>
					<?php echo mdv_dash_membership_panel( $user ); ?>
					<?php echo mdv_dash_results_panel( mdv_user_learning_records( $user ), __( 'My own courses, progress & marks', 'mdv-safety' ) ); ?>
					<?php echo mdv_dash_profile_panel( $user ); ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

function mdv_dash_department_panel( $dept_totals ) {
	$html = mdv_dash_panel_open( __( 'Completion by department', 'mdv-safety' ) );
	if ( empty( $dept_totals ) ) {
		return $html . '<p class="ig-dash-empty">' . esc_html__( 'Assign courses to employees to see completion by department.', 'mdv-safety' ) . '</p></section>';
	}
	$html .= '<div class="ig-dash-meters">';
	foreach ( $dept_totals as $dept => $t ) {
		$pct   = intval( round( $t['sum'] / max( 1, $t['count'] ) ) );
		$html .= '<div><div class="ig-dash-meter-head"><span>' . esc_html( $dept ) . '</span><b>' . $pct . '%</b></div>' . mdv_dash_bar( $pct ) . '</div>';
	}
	return $html . '</div></section>';
}

function mdv_dash_employees_panel( $rows, $courses, $show_add_open = false ) {
	ob_start();
	$tools  = '<div class="ig-dash-tools">';
	$tools .= '<label class="ig-dash-search">' . mdv_icon( 'search' ) . '<input type="search" class="mdv-input" placeholder="' . esc_attr__( 'Search', 'mdv-safety' ) . '" data-dash-search aria-label="' . esc_attr__( 'Search employees', 'mdv-safety' ) . '"></label>';
	$tools .= '<button type="button" class="mdv-btn mdv-btn-primary ig-btn-sm" data-dash-add-toggle>' . mdv_icon( 'plus' ) . esc_html__( 'Add', 'mdv-safety' ) . '</button>';
	$tools .= '</div>';
	echo mdv_dash_panel_open( __( 'Employees', 'mdv-safety' ), $tools );
	?>
	<form class="ig-dash-form is-3" data-dash-add-form <?php echo $show_add_open ? '' : 'hidden'; ?> onsubmit="return window.mdvDashAddEmployee(event, this)" style="margin-bottom:1rem;">
		<label class="mdv-label"><?php esc_html_e( 'Full name', 'mdv-safety' ); ?><input type="text" name="name" required class="mdv-input"></label>
		<label class="mdv-label"><?php esc_html_e( 'Work email', 'mdv-safety' ); ?><input type="email" name="email" required class="mdv-input"></label>
		<label class="mdv-label"><?php esc_html_e( 'Department', 'mdv-safety' ); ?><input type="text" name="department" class="mdv-input" placeholder="<?php esc_attr_e( 'Operations', 'mdv-safety' ); ?>"></label>
		<button type="submit" class="mdv-btn mdv-btn-primary"><?php esc_html_e( 'Add employee', 'mdv-safety' ); ?></button>
	</form>
	<p class="ig-dash-msg" data-dash-msg hidden></p>
	<?php if ( empty( $rows ) ) : ?>
		<p class="ig-dash-empty"><?php esc_html_e( 'No employees yet. Click Add to invite your first employee — they receive an email to set their password.', 'mdv-safety' ); ?></p>
	<?php else : ?>
		<div class="ig-dash-table-wrap">
			<table class="ig-dash-table">
				<thead><tr>
					<th><?php esc_html_e( 'Employee', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Department', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Assigned course', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Status', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Progress', 'mdv-safety' ); ?></th>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'mdv-safety' ); ?></span></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $r ) : ?>
					<tr data-dash-row="<?php echo esc_attr( strtolower( $r['emp']->display_name . ' ' . $r['emp']->user_email . ' ' . $r['dept'] ) ); ?>">
						<td class="ig-dash-person"><b><?php echo esc_html( $r['emp']->display_name ); ?></b><span><?php echo esc_html( $r['emp']->user_email ); ?></span></td>
						<td><?php echo esc_html( $r['dept'] ); ?></td>
						<td><?php echo $r['course'] ? esc_html( get_the_title( $r['course'] ) ) : '—'; ?></td>
						<td><span class="ig-dash-status is-tone-<?php echo esc_attr( $r['st'][1] ); ?>"><?php echo esc_html( $r['st'][0] ); ?></span></td>
						<td><span style="font-size:0.75rem;font-variant-numeric:tabular-nums;"><?php echo intval( $r['st'][2] ); ?>%</span></td>
						<td><button type="button" class="ig-dash-icon-btn" data-dash-remove="<?php echo intval( $r['emp']->ID ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'mdv-safety' ), $r['emp']->display_name ) ); ?>"><?php echo mdv_icon( 'trash-2' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	</section>
	<?php
	return ob_get_clean();
}

/* ---------------------------------------------------------------------------
 * Admin overview
 * ------------------------------------------------------------------------- */

function mdv_render_admin_dashboard() {
	if ( ! is_user_logged_in() ) {
		return mdv_dash_login_required();
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return '<div class="ig-dash-wrap"><div class="mdv-container" style="padding:4rem 0;"><p class="ig-dash-empty" style="text-align:center;">' . esc_html__( 'Administrators only.', 'mdv-safety' ) . '</p></div></div>';
	}
	global $wpdb;
	$bk   = $wpdb->prefix . 'mdv_bookings';
	$now  = current_time( 'mysql' );
	$d30  = wp_date( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
	$d60  = wp_date( 'Y-m-d H:i:s', strtotime( '-60 days' ) );

	$enrol_now  = intval( $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(participants),0) FROM $bk WHERE status='paid' AND created_at >= %s", $d30 ) ) );
	$enrol_prev = intval( $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(participants),0) FROM $bk WHERE status='paid' AND created_at >= %s AND created_at < %s", $d60, $d30 ) ) );
	$rev_now    = floatval( $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total_amount),0) FROM $bk WHERE status='paid' AND created_at >= %s", $d30 ) ) );
	$rev_prev   = floatval( $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total_amount),0) FROM $bk WHERE status='paid' AND created_at >= %s AND created_at < %s", $d60, $d30 ) ) );
	$prog_total = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mdv_progress" ) );
	$prog_done  = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mdv_progress WHERE quiz_passed = 1" ) );
	$businesses = count( get_users( array( 'role' => 'mdv_business_manager', 'fields' => 'ID' ) ) );
	$popular    = (array) $wpdb->get_results( "SELECT course_id, course_title, COUNT(*) AS n FROM $bk WHERE status='paid' GROUP BY course_id, course_title ORDER BY n DESC LIMIT 5", ARRAY_A );
	$max_pop    = $popular ? max( 1, intval( $popular[0]['n'] ) ) : 1;

	$change = function( $now_v, $prev_v ) {
		if ( $prev_v <= 0 ) {
			return '';
		}
		$pct = round( ( ( $now_v - $prev_v ) / $prev_v ) * 100 );
		return ( $pct >= 0 ? '+' : '' ) . $pct . '%';
	};

	$user = wp_get_current_user();
	ob_start();
	?>
	<?php
	// Data for the management tabs.
	$courses_all = get_posts( array( 'post_type' => 'hs_course', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
	$recent_bk   = (array) $wpdb->get_results( "SELECT * FROM $bk ORDER BY created_at DESC LIMIT 50", ARRAY_A );
	$members     = get_users( array( 'role__in' => array( 'subscriber', 'mdv_employee', 'mdv_business_manager', 'mdv_trainer' ), 'number' => 100, 'orderby' => 'registered', 'order' => 'DESC' ) );
	$checks      = function_exists( 'mdv_launch_checks' ) ? mdv_launch_checks() : array();
	$ready       = count( array_filter( $checks, function( $c ) { return $c[0]; } ) );
	$launch      = $checks ? intval( round( $ready / count( $checks ) * 100 ) ) : 0;
	$setup       = array();
	foreach ( $courses_all as $c ) {
		$setup[ $c->ID ] = function_exists( 'mdv_ov_course_setup' ) ? mdv_ov_course_setup( $c->ID ) : array( 'pct' => 0, 'missing' => array() );
	}
	$setup_avg = $setup ? intval( round( array_sum( wp_list_pluck( $setup, 'pct' ) ) / count( $setup ) ) ) : 0;
	$status_url = function( $id, $st ) {
		return wp_nonce_url( add_query_arg( array( 'page' => 'mdv-bookings', 'mdv_set_status' => $st, 'booking' => intval( $id ) ), admin_url( 'admin.php' ) ), 'mdv_booking_status' );
	};
	?>
	<div class="ig-dash-wrap" data-dash>
		<div class="mdv-container ig-dash-grid">
			<?php
			echo mdv_dash_sidebar( $user, __( 'Administrator', 'mdv-safety' ), array(
				array( 'overview', __( 'Overview', 'mdv-safety' ), 'layout-dashboard' ),
				array( 'courses', __( 'Courses', 'mdv-safety' ), 'book-open' ),
				array( 'bookings', __( 'Bookings', 'mdv-safety' ), 'receipt' ),
				array( 'members', __( 'Members', 'mdv-safety' ), 'users' ),
				array( 'reports', __( 'Reports', 'mdv-safety' ), 'chart-column' ),
				array( 'wpadmin', __( 'WordPress admin', 'mdv-safety' ), 'settings', admin_url( 'admin.php?page=mdv-safety-platform' ) ),
			) );
			?>
			<div class="ig-dash-main">
				<div class="ig-dash-panelset" data-dash-panel="overview">
					<div class="ig-dash-hero is-row">
						<div>
							<p class="ig-dash-hero-kicker"><?php esc_html_e( 'Platform overview', 'mdv-safety' ); ?></p>
							<h1><?php echo esc_html( sprintf( __( 'Launch readiness %d%%', 'mdv-safety' ), $launch ) ); ?></h1>
							<p class="ig-dash-hero-sub"><?php echo esc_html( sprintf( __( '%1$d of %2$d launch steps done · course setup %3$d%%', 'mdv-safety' ), $ready, count( $checks ), $setup_avg ) ); ?></p>
							<div style="margin-top:1rem;max-width:26rem;"><?php echo mdv_dash_bar( $launch, $launch >= 100 ); ?></div>
						</div>
						<a class="mdv-btn mdv-btn-gold" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=hs_course' ) ); ?>"><?php echo mdv_icon( 'plus' ); ?><?php esc_html_e( 'Add course', 'mdv-safety' ); ?></a>
					</div>
					<div class="ig-dash-stats">
						<?php
						echo mdv_dash_stat( __( 'Enrolments (30d)', 'mdv-safety' ), number_format_i18n( $enrol_now ), $change( $enrol_now, $enrol_prev ), 'primary' );
						echo mdv_dash_stat( __( 'Revenue (30d)', 'mdv-safety' ), mdv_currency_symbol() . number_format_i18n( $rev_now ), $change( $rev_now, $rev_prev ), 'success' );
						echo mdv_dash_stat( __( 'Completion rate', 'mdv-safety' ), ( $prog_total ? round( $prog_done / $prog_total * 100 ) : 0 ) . '%' );
						echo mdv_dash_stat( __( 'Active businesses', 'mdv-safety' ), number_format_i18n( $businesses ) );
						?>
					</div>
					<?php echo mdv_dash_panel_open( __( 'Most popular courses', 'mdv-safety' ) ); ?>
					<?php if ( empty( $popular ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'Bookings will appear here once customers start booking.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<div class="ig-dash-meters">
							<?php foreach ( $popular as $p ) : ?>
								<div>
									<div class="ig-dash-meter-head"><span><?php echo esc_html( $p['course_title'] ); ?></span><b><?php echo esc_html( sprintf( _n( '%d booking', '%d bookings', intval( $p['n'] ), 'mdv-safety' ), intval( $p['n'] ) ) ); ?></b></div>
									<?php echo mdv_dash_bar( round( intval( $p['n'] ) / $max_pop * 90 ) ); ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					</section>
					<?php echo mdv_dash_panel_open( __( 'Launch checklist', 'mdv-safety' ), '<a class="mdv-btn mdv-btn-outline ig-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=mdv-launch-checklist' ) ) . '">' . esc_html__( 'Open', 'mdv-safety' ) . '</a>' ); ?>
						<div class="ig-dash-list">
							<?php foreach ( $checks as $c ) : ?>
								<div class="ig-dash-row" style="padding:0.75rem 1rem;">
									<span class="ig-dash-status is-tone-<?php echo $c[0] ? 'success' : 'warning'; ?>"><?php echo $c[0] ? esc_html__( 'Done', 'mdv-safety' ) : esc_html__( 'To do', 'mdv-safety' ); ?></span>
									<div class="ig-dash-row-main"><p class="ig-dash-row-title" style="font-size:0.875rem;"><?php echo $c[0] ? esc_html( $c[1] ) : '<a href="' . esc_url( $c[3] ) . '" style="color:inherit;">' . esc_html( $c[1] ) . '</a>'; ?></p></div>
								</div>
							<?php endforeach; ?>
						</div>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="courses" hidden>
					<?php echo mdv_dash_panel_open( __( 'Courses & setup progress', 'mdv-safety' ), '<div class="ig-dash-tools"><a class="mdv-btn mdv-btn-outline ig-btn-sm" href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=hs_course_category&post_type=hs_course' ) ) . '">' . esc_html__( 'Categories', 'mdv-safety' ) . '</a><a class="mdv-btn mdv-btn-primary ig-btn-sm" href="' . esc_url( admin_url( 'post-new.php?post_type=hs_course' ) ) . '">' . mdv_icon( 'plus' ) . esc_html__( 'Add course', 'mdv-safety' ) . '</a></div>' ); ?>
					<div class="ig-dash-table-wrap">
						<table class="ig-dash-table">
							<thead><tr><th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Category', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Price', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Setup', 'mdv-safety' ); ?></th><th></th></tr></thead>
							<tbody>
							<?php foreach ( $courses_all as $c ) :
								$pr = floatval( get_post_meta( $c->ID, '_mdv_price', true ) );
								$st = $setup[ $c->ID ]; ?>
								<tr>
									<td class="ig-dash-person"><b><?php echo esc_html( $c->post_title ); ?><?php echo 'draft' === $c->post_status ? ' <span class="ig-dash-status is-tone-muted">' . esc_html__( 'Draft', 'mdv-safety' ) . '</span>' : ''; ?></b><span><?php echo esc_html( mdv_dash_format_label( get_post_meta( $c->ID, '_mdv_format', true ) ?: 'face_to_face' ) ); ?></span></td>
									<td><?php echo esc_html( function_exists( 'mdv_course_category_label' ) ? mdv_course_category_label( $c->ID ) : '' ); ?></td>
									<td><?php echo $pr > 0 ? esc_html( mdv_currency_symbol() . number_format_i18n( $pr ) ) : '—'; ?></td>
									<td><div class="ig-dash-progress-cell" style="width:9rem;"><?php echo mdv_dash_bar( $st['pct'], $st['pct'] >= 100 ); ?><span style="font-size:0.75rem;"><?php echo intval( $st['pct'] ); ?>%</span></div><?php if ( $st['missing'] ) : ?><span style="font-size:0.72rem;color:var(--ig-muted-fg);"><?php echo esc_html( sprintf( __( 'Missing: %s', 'mdv-safety' ), implode( ', ', $st['missing'] ) ) ); ?></span><?php endif; ?></td>
									<td style="white-space:nowrap;"><a class="mdv-btn mdv-btn-outline ig-btn-sm" href="<?php echo esc_url( get_edit_post_link( $c->ID ) ); ?>"><?php esc_html_e( 'Edit', 'mdv-safety' ); ?></a> <a class="mdv-btn mdv-btn-outline ig-btn-sm" href="<?php echo esc_url( get_permalink( $c->ID ) ); ?>" target="_blank"><?php esc_html_e( 'View', 'mdv-safety' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="bookings" hidden>
					<?php echo mdv_dash_panel_open( __( 'Bookings', 'mdv-safety' ), '<a class="mdv-btn mdv-btn-outline ig-btn-sm" href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=mdv-bookings&mdv_export_csv=1' ), 'mdv_export_accounting' ) ) . '">' . esc_html__( 'Export CSV', 'mdv-safety' ) . '</a>' ); ?>
					<?php if ( empty( $recent_bk ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'No bookings yet.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<div class="ig-dash-table-wrap">
							<table class="ig-dash-table">
								<thead><tr><th><?php esc_html_e( 'Customer', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Total', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Status', 'mdv-safety' ); ?></th><th></th></tr></thead>
								<tbody>
								<?php foreach ( $recent_bk as $b ) :
									$tone = 'paid' === $b['status'] ? 'success' : 'danger'; ?>
									<tr>
										<td class="ig-dash-person"><b><?php echo esc_html( $b['customer_name'] ); ?></b><span><?php echo esc_html( $b['receipt_number'] . ' · ' . mysql2date( 'j M Y', $b['created_at'] ) ); ?></span></td>
										<td class="ig-dash-person"><b><?php echo esc_html( $b['course_title'] ); ?></b><span><?php echo esc_html( $b['session_label'] . ' · ' . sprintf( _n( '%d participant', '%d participants', intval( $b['participants'] ), 'mdv-safety' ), intval( $b['participants'] ) ) ); ?></span></td>
										<td style="font-weight:700;"><?php echo esc_html( ( mdv_allowed_currencies()[ $b['currency'] ?? 'EUR' ] ?? '€' ) . number_format_i18n( floatval( $b['total_amount'] ), 2 ) ); ?></td>
										<td><span class="ig-dash-status is-tone-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( ucfirst( $b['status'] ) ); ?></span></td>
										<td style="white-space:nowrap;font-size:0.8rem;">
											<?php foreach ( array( 'paid' => __( 'Paid', 'mdv-safety' ), 'cancelled' => __( 'Cancel', 'mdv-safety' ), 'refunded' => __( 'Refunded', 'mdv-safety' ) ) as $stk => $lbl ) :
												if ( $stk === $b['status'] ) {
													continue;
												} ?>
												<a href="<?php echo esc_url( $status_url( $b['id'], $stk ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Change this booking status?', 'mdv-safety' ) ); ?>');"><?php echo esc_html( $lbl ); ?></a>&nbsp;
											<?php endforeach; ?>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="members" hidden>
					<?php echo mdv_dash_panel_open( __( 'Members, progress & marks', 'mdv-safety' ), '<label class="ig-dash-search">' . mdv_icon( 'search' ) . '<input type="search" class="mdv-input" placeholder="' . esc_attr__( 'Search', 'mdv-safety' ) . '" data-dash-search></label>' ); ?>
					<?php if ( empty( $members ) ) : ?>
						<p class="ig-dash-empty"><?php esc_html_e( 'No members yet.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<div class="ig-dash-table-wrap">
							<table class="ig-dash-table">
								<thead><tr><th><?php esc_html_e( 'Member', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Membership', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Courses', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Progress', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Avg mark', 'mdv-safety' ); ?></th><th></th></tr></thead>
								<tbody>
								<?php foreach ( $members as $m ) :
									$rec    = mdv_user_learning_records( $m );
									$avg    = $rec ? intval( round( array_sum( wp_list_pluck( $rec, 'pct' ) ) / count( $rec ) ) ) : 0;
									$scores = array_filter( wp_list_pluck( $rec, 'score' ), function( $v ) { return null !== $v; } );
									$mark   = $scores ? intval( round( array_sum( $scores ) / count( $scores ) ) ) : null; ?>
									<tr data-dash-row="<?php echo esc_attr( strtolower( $m->display_name . ' ' . $m->user_email . ' ' . mdv_user_company( $m ) ) ); ?>">
										<td class="ig-dash-person"><b><?php echo esc_html( $m->display_name ); ?></b><span><?php echo esc_html( $m->user_email ); ?></span></td>
										<td class="ig-dash-person"><b><?php echo esc_html( mdv_user_role_label( $m ) ); ?></b><span><?php echo esc_html( mdv_user_company( $m ) ?: sprintf( __( 'Since %s', 'mdv-safety' ), mysql2date( 'M Y', $m->user_registered ) ) ); ?></span></td>
										<td><?php echo count( $rec ); ?></td>
										<td><div class="ig-dash-progress-cell" style="width:8rem;"><?php echo mdv_dash_bar( $avg, $avg >= 100 ); ?><span style="font-size:0.75rem;"><?php echo intval( $avg ); ?>%</span></div></td>
										<td style="font-weight:700;"><?php echo null === $mark ? '—' : intval( $mark ) . '%'; ?></td>
										<td><a class="mdv-btn mdv-btn-outline ig-btn-sm" href="<?php echo esc_url( function_exists( 'mdv_admin_learner_url' ) ? mdv_admin_learner_url( $m->ID ) : get_edit_user_link( $m->ID ) ); ?>"><?php esc_html_e( 'Dashboard', 'mdv-safety' ); ?></a></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
					</section>
				</div>

				<div class="ig-dash-panelset" data-dash-panel="reports" hidden>
					<?php echo mdv_dash_panel_open( __( 'Reports & exports', 'mdv-safety' ) ); ?>
						<div class="ig-dash-list">
							<div class="ig-dash-row"><div class="ig-dash-row-main"><p class="ig-dash-row-title"><?php esc_html_e( 'Accounting ledger (Stripe & VAT)', 'mdv-safety' ); ?></p><p class="ig-dash-row-meta"><?php esc_html_e( 'All bookings with receipt numbers, VAT and totals — CSV for your accountant.', 'mdv-safety' ); ?></p></div><a class="mdv-btn mdv-btn-primary ig-btn-sm" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=mdv-bookings&mdv_export_csv=1' ), 'mdv_export_accounting' ) ); ?>"><?php esc_html_e( 'Download CSV', 'mdv-safety' ); ?></a></div>
							<div class="ig-dash-row"><div class="ig-dash-row-main"><p class="ig-dash-row-title"><?php esc_html_e( 'Learners & results', 'mdv-safety' ); ?></p><p class="ig-dash-row-meta"><?php esc_html_e( 'Every member with enrolled courses, progress, quiz marks and certificates.', 'mdv-safety' ); ?></p></div><a class="mdv-btn mdv-btn-outline ig-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-learners' ) ); ?>"><?php esc_html_e( 'Open', 'mdv-safety' ); ?></a></div>
							<div class="ig-dash-row"><div class="ig-dash-row-main"><p class="ig-dash-row-title"><?php esc_html_e( 'Full platform overview', 'mdv-safety' ); ?></p><p class="ig-dash-row-meta"><?php esc_html_e( 'Revenue chart, seat fill, course setup and launch checklist.', 'mdv-safety' ); ?></p></div><a class="mdv-btn mdv-btn-outline ig-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-safety-platform' ) ); ?>"><?php esc_html_e( 'Open', 'mdv-safety' ); ?></a></div>
						</div>
					</section>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}


/* ---------------------------------------------------------------------------
 * Admin preview: an administrator opening a role dashboard picks which
 * user's dashboard to view (?view_as=ID), so the real data shows instead of
 * the admin's own (empty) account.
 * ------------------------------------------------------------------------- */
function mdv_dash_viewed_user( $role ) {
	$me = wp_get_current_user();
	if ( ! current_user_can( 'manage_options' ) ) {
		return $me;
	}
	$people = get_users( array( 'role' => $role, 'orderby' => 'login', 'order' => 'ASC', 'number' => 200 ) );
	if ( empty( $people ) ) {
		$GLOBALS['mdv_dash_switcher'] = '';
		return $me;
	}
	$pick = isset( $_GET['view_as'] ) ? intval( $_GET['view_as'] ) : 0;
	$sel  = null;
	foreach ( $people as $p ) {
		if ( $p->ID === $pick ) {
			$sel = $p;
		}
	}
	if ( ! $sel ) {
		$sel = $people[0];
		if ( 'mdv_business_manager' === $role ) {
			// Default to the manager with the biggest team.
			$best = -1;
			foreach ( $people as $p ) {
				$n = count( get_users( array( 'meta_key' => 'mdv_manager_id', 'meta_value' => $p->ID, 'fields' => 'ID' ) ) );
				if ( $n > $best ) {
					$best = $n;
					$sel  = $p;
				}
			}
		}
	}
	$opts = '';
	foreach ( $people as $p ) {
		$opts .= sprintf( '<option value="%d"%s>%s (%s)</option>', $p->ID, selected( $p->ID, $sel->ID, false ), esc_html( $p->display_name ), esc_html( $p->user_login ) );
	}
	$GLOBALS['mdv_dash_switcher'] = '<div class="mdv-container" style="padding-top:1.25rem;"><form method="get" class="ig-card-surface" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.75rem;padding:0.75rem 1rem;border-left:4px solid var(--ig-gold, #c9a24a);">'
		. '<strong style="font-size:0.875rem;">' . esc_html__( 'Admin preview — viewing the dashboard of:', 'mdv-safety' ) . '</strong>'
		. '<select name="view_as" class="mdv-input" style="max-width:22rem;" onchange="this.form.submit()">' . $opts . '</select>'
		. '<span style="font-size:0.8rem;color:var(--ig-muted-fg);">' . esc_html__( 'Only administrators see this bar. Actions here still run as your admin account.', 'mdv-safety' ) . '</span></form></div>';
	return $sel;
}

function mdv_dash_with_switcher( $cb ) {
	return function( $atts = array() ) use ( $cb ) {
		$GLOBALS['mdv_dash_switcher'] = '';
		$html = call_user_func( $cb, $atts );
		return ( $GLOBALS['mdv_dash_switcher'] ?? '' ) . $html;
	};
}

add_shortcode( 'mdv_student_dashboard', mdv_dash_with_switcher( 'mdv_render_student_dashboard' ) );
add_shortcode( 'mdv_employee_dashboard', mdv_dash_with_switcher( 'mdv_render_employee_dashboard' ) );
add_shortcode( 'mdv_business_dashboard', mdv_dash_with_switcher( 'mdv_render_business_dashboard' ) );
add_shortcode( 'mdv_admin_dashboard', 'mdv_render_admin_dashboard' );

/* ---------------------------------------------------------------------------
 * Legal pages (Lovable "Legal" layout: page hero + sections)
 * ------------------------------------------------------------------------- */

function mdv_legal_content() {
	return array(
		'privacy' => array(
			'title'    => __( 'Privacy Policy', 'mdv-safety' ),
			'sections' => array(
				__( 'Who we are', 'mdv-safety' )   => __( 'I&G Training Academy is the data controller for personal information collected through this website.', 'mdv-safety' ),
				__( 'What we collect', 'mdv-safety' ) => __( 'Contact details, booking information, training progress and payment confirmations.', 'mdv-safety' ),
				__( 'How we use it', 'mdv-safety' ) => __( 'To deliver training, issue certificates, process bookings and, with consent, send course updates.', 'mdv-safety' ),
				__( 'Your rights', 'mdv-safety' )   => __( 'You can access, correct or delete your data, and withdraw marketing consent at any time.', 'mdv-safety' ),
			),
		),
		'terms'   => array(
			'title'    => __( 'Terms & Conditions', 'mdv-safety' ),
			'sections' => array(
				__( 'Bookings', 'mdv-safety' )                 => __( 'A booking is confirmed once payment has been verified.', 'mdv-safety' ),
				__( 'Cancellations & transfers', 'mdv-safety' ) => __( 'Details of cancellation windows and transfer options will be set out here.', 'mdv-safety' ),
				__( 'Online access', 'mdv-safety' )            => __( 'Pre-recorded course access is personal and non-transferable.', 'mdv-safety' ),
				__( 'Certificates', 'mdv-safety' )             => __( 'Certificates are issued when all course and assessment criteria are met.', 'mdv-safety' ),
			),
		),
		'cookies' => array(
			'title'    => __( 'Cookie Policy', 'mdv-safety' ),
			'sections' => array(
				__( 'What are cookies?', 'mdv-safety' ) => __( 'Small files stored on your device to help the site work and improve.', 'mdv-safety' ),
				__( 'Essential cookies', 'mdv-safety' ) => __( 'Needed for login, booking and security.', 'mdv-safety' ),
				__( 'Analytics cookies', 'mdv-safety' ) => __( 'Used only with your consent to understand how the site is used.', 'mdv-safety' ),
				__( 'Managing cookies', 'mdv-safety' )  => __( 'You can change your preferences at any time.', 'mdv-safety' ),
			),
		),
	);
}

add_shortcode( 'mdv_legal_page', function( $atts ) {
	$a    = shortcode_atts( array( 'type' => 'privacy', 'note' => __( "Placeholder text — final wording to be provided by the academy's legal advisers.", 'mdv-safety' ) ), $atts );
	$all  = mdv_legal_content();
	$page = $all[ $a['type'] ] ?? $all['privacy'];
	ob_start();
	?>
	<section class="ig-page-hero">
		<div class="mdv-container">
			<p class="ig-eyebrow"><?php esc_html_e( 'Legal', 'mdv-safety' ); ?></p>
			<h1 class="ig-page-hero-title"><?php echo esc_html( $page['title'] ); ?></h1>
			<?php if ( $a['note'] ) : ?>
				<div class="ig-page-hero-sub"><?php echo esc_html( $a['note'] ); ?></div>
			<?php endif; ?>
		</div>
	</section>
	<div class="mdv-container" style="max-width:48rem;padding-top:4rem;padding-bottom:4rem;display:flex;flex-direction:column;gap:2rem;">
		<?php foreach ( $page['sections'] as $h => $p ) : ?>
			<section>
				<h2 style="margin:0;font-size:1.25rem;font-weight:700;"><?php echo esc_html( $h ); ?></h2>
				<p style="margin:0.5rem 0 0;color:var(--ig-muted-fg);"><?php echo esc_html( $p ); ?></p>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
} );

/* ---------------------------------------------------------------------------
 * Role-based routing
 * ------------------------------------------------------------------------- */

function mdv_account_url_for_user( $user ) {
	if ( ! $user || ! $user->ID ) {
		return home_url( '/login/' );
	}
	$roles = (array) $user->roles;
	if ( user_can( $user, 'manage_options' ) ) {
		return home_url( '/admin-dashboard/' );
	}
	if ( in_array( 'mdv_business_manager', $roles, true ) ) {
		return home_url( '/business/' );
	}
	if ( in_array( 'mdv_employee', $roles, true ) ) {
		return home_url( '/employee/' );
	}
	if ( in_array( 'mdv_trainer', $roles, true ) ) {
		return home_url( '/trainer/' );
	}
	return home_url( '/dashboard/' );
}

/**
 * Send front-end logins (and the /account/ shortcut) to the right dashboard.
 */
add_filter( 'login_redirect', function( $redirect_to, $requested, $user ) {
	if ( is_wp_error( $user ) || ! $user ) {
		return $redirect_to;
	}
	$is_default = empty( $requested ) || false !== strpos( $requested, 'wp-admin' ) || false !== strpos( $requested, 'mdv_account=1' );
	if ( $is_default && ( ! user_can( $user, 'manage_options' ) || false !== strpos( (string) $requested, 'mdv_account=1' ) ) ) {
		return mdv_account_url_for_user( $user );
	}
	return $redirect_to;
}, 20, 3 );

add_action( 'template_redirect', function() {
	if ( isset( $_GET['mdv_account'] ) ) {
		wp_safe_redirect( is_user_logged_in() ? mdv_account_url_for_user( wp_get_current_user() ) : home_url( '/login/' ) );
		exit;
	}
	if ( is_page( 'login' ) && is_user_logged_in() && ! isset( $_GET['elementor-preview'] ) && ! is_customize_preview() ) {
		wp_safe_redirect( mdv_account_url_for_user( wp_get_current_user() ) );
		exit;
	}
	if ( ! is_404() ) {
		return;
	}
	// Lovable URLs -> WordPress pages, so links shared from the prototype keep working.
	$map  = array(
		'businesses' => '/business-portal/',
		'privacy'    => '/privacy-policy/',
		'register'   => '/login/',
	);
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	if ( isset( $map[ $path ] ) ) {
		wp_safe_redirect( home_url( $map[ $path ] ), 301 );
		exit;
	}
} );

/**
 * Only administrators use wp-admin. Everyone else (learners, employees, business
 * managers and any other role) is sent to their front-end dashboard.
 * Background requests WordPress needs (AJAX, admin-post forms, uploads) still work.
 */
add_action( 'admin_init', function() {
	if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = isset( $_SERVER['PHP_SELF'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) ) : '';
	if ( in_array( $page, array( 'admin-post.php', 'async-upload.php', 'admin-ajax.php' ), true ) ) {
		return;
	}
	wp_safe_redirect( mdv_account_url_for_user( wp_get_current_user() ) );
	exit;
}, 1 );

add_filter( 'show_admin_bar', function( $show ) {
	return current_user_can( 'manage_options' ) ? $show : false;
} );
