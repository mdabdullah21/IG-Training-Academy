<?php
/**
 * I&G Academy → Learners & Members.
 * A list of every learner, employee and business manager, and a personal
 * dashboard per user: membership, enrolled courses, progress, quiz marks,
 * certificates and bookings.
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mdv_admin_learner_url( $user_id ) {
	return add_query_arg( array( 'page' => 'mdv-learners', 'user' => intval( $user_id ) ), admin_url( 'admin.php' ) );
}

// "Learning dashboard" link on the WordPress Users screen.
add_filter( 'user_row_actions', function( $actions, $user ) {
	if ( current_user_can( 'list_users' ) && ! user_can( $user, 'manage_options' ) ) {
		$actions['mdv_learning'] = '<a href="' . esc_url( mdv_admin_learner_url( $user->ID ) ) . '">' . esc_html__( 'Learning dashboard', 'mdv-safety' ) . '</a>';
	}
	return $actions;
}, 10, 2 );

function mdv_render_admin_learners_page() {
	if ( ! current_user_can( 'list_users' ) ) {
		return;
	}
	$uid = isset( $_GET['user'] ) ? intval( $_GET['user'] ) : 0;
	if ( $uid && get_userdata( $uid ) ) {
		mdv_render_admin_learner_detail( get_userdata( $uid ) );
		return;
	}

	$role   = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$paged  = max( 1, isset( $_GET['paged'] ) ? intval( $_GET['paged'] ) : 1 );
	$roles  = array( 'subscriber', 'mdv_employee', 'mdv_business_manager', 'mdv_trainer' );
	$args   = array(
		'role__in' => in_array( $role, $roles, true ) ? array( $role ) : $roles,
		'number'   => 25,
		'paged'    => $paged,
		'orderby'  => 'registered',
		'order'    => 'DESC',
	);
	if ( $search ) {
		$args['search']         = '*' . $search . '*';
		$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
	}
	$q     = new WP_User_Query( $args );
	$users = $q->get_results();
	$pages = max( 1, ceil( $q->get_total() / 25 ) );
	$base  = admin_url( 'admin.php?page=mdv-learners' );
	?>
	<div class="wrap igov">
		<hr class="wp-header-end" style="display:none">
		<?php mdv_igov_styles(); ?>
		<section class="igov-hero" style="grid-template-columns:1fr;">
			<div>
				<p class="igov-kicker"><?php esc_html_e( 'Learners & Members', 'mdv-safety' ); ?></p>
				<h1><?php esc_html_e( 'Every member, their courses and their results', 'mdv-safety' ); ?></h1>
				<p><?php echo esc_html( sprintf( _n( '%d member found', '%d members found', $q->get_total(), 'mdv-safety' ), $q->get_total() ) ); ?></p>
				<div class="igov-actions">
					<?php foreach ( array( '' => __( 'All', 'mdv-safety' ), 'subscriber' => __( 'Learners', 'mdv-safety' ), 'mdv_employee' => __( 'Employees', 'mdv-safety' ), 'mdv_business_manager' => __( 'Business managers', 'mdv-safety' ), 'mdv_trainer' => __( 'Trainers', 'mdv-safety' ) ) as $r => $label ) : ?>
						<a class="igov-btn <?php echo $r === $role ? 'is-gold' : ''; ?>" href="<?php echo esc_url( $r ? add_query_arg( 'role', $r, $base ) : $base ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
			</div>
		</section>

		<div class="igov-card">
			<form method="get" style="display:flex;gap:8px;margin-bottom:14px;">
				<input type="hidden" name="page" value="mdv-learners">
				<?php if ( $role ) : ?><input type="hidden" name="role" value="<?php echo esc_attr( $role ); ?>"><?php endif; ?>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name or email', 'mdv-safety' ); ?>" class="regular-text">
				<button class="button"><?php esc_html_e( 'Search', 'mdv-safety' ); ?></button>
			</form>
			<?php if ( empty( $users ) ) : ?>
				<p class="igov-empty"><?php esc_html_e( 'No members yet. Learners appear here when they register, book a course or are added by a business.', 'mdv-safety' ); ?></p>
			<?php else : ?>
				<table class="igov-table">
					<thead><tr>
						<th><?php esc_html_e( 'Member', 'mdv-safety' ); ?></th>
						<th><?php esc_html_e( 'Membership', 'mdv-safety' ); ?></th>
						<th><?php esc_html_e( 'Courses', 'mdv-safety' ); ?></th>
						<th style="width:180px;"><?php esc_html_e( 'Average progress', 'mdv-safety' ); ?></th>
						<th><?php esc_html_e( 'Avg mark', 'mdv-safety' ); ?></th>
						<th><?php esc_html_e( 'Certificates', 'mdv-safety' ); ?></th>
						<th><?php esc_html_e( 'Joined', 'mdv-safety' ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $users as $u ) :
						$rec    = mdv_user_learning_records( $u );
						$avg    = $rec ? intval( round( array_sum( wp_list_pluck( $rec, 'pct' ) ) / count( $rec ) ) ) : 0;
						$scores = array_filter( wp_list_pluck( $rec, 'score' ), function( $v ) { return null !== $v; } );
						$mark   = $scores ? intval( round( array_sum( $scores ) / count( $scores ) ) ) : null;
						$certs  = count( array_filter( $rec, function( $r ) { return ! empty( $r['cert'] ); } ) );
						$co     = mdv_user_company( $u ); ?>
						<tr>
							<td><a href="<?php echo esc_url( mdv_admin_learner_url( $u->ID ) ); ?>"><?php echo esc_html( $u->display_name ); ?></a><br><span class="igov-sub"><?php echo esc_html( $u->user_email ); ?></span></td>
							<td><span class="igov-pill"><?php echo esc_html( mdv_user_role_label( $u ) ); ?></span><?php if ( $co ) : ?><br><span class="igov-sub"><?php echo esc_html( $co ); ?></span><?php endif; ?></td>
							<td><strong><?php echo count( $rec ); ?></strong></td>
							<td><div style="display:flex;align-items:center;gap:8px;"><div style="flex:1;"><div class="igov-bar"><span class="is-<?php echo $avg >= 80 ? 'green' : ( $avg >= 40 ? 'blue' : 'gold' ); ?>" style="width:<?php echo intval( $avg ); ?>%"></span></div></div><strong style="font-size:12px;"><?php echo intval( $avg ); ?>%</strong></div></td>
							<td><strong><?php echo null === $mark ? '—' : intval( $mark ) . '%'; ?></strong></td>
							<td><?php echo intval( $certs ); ?></td>
							<td><span class="igov-sub"><?php echo esc_html( mysql2date( 'j M Y', $u->user_registered ) ); ?></span></td>
							<td><a class="button" href="<?php echo esc_url( mdv_admin_learner_url( $u->ID ) ); ?>"><?php esc_html_e( 'View dashboard', 'mdv-safety' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $pages > 1 ) : ?>
					<p style="margin-top:14px;"><?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

function mdv_render_admin_learner_detail( $u ) {
	global $wpdb;
	$rec       = mdv_user_learning_records( $u );
	$bookings  = mdv_dash_bookings( $u );
	$avg       = $rec ? intval( round( array_sum( wp_list_pluck( $rec, 'pct' ) ) / count( $rec ) ) ) : 0;
	$scores    = array_filter( wp_list_pluck( $rec, 'score' ), function( $v ) { return null !== $v; } );
	$mark      = $scores ? intval( round( array_sum( $scores ) / count( $scores ) ) ) : null;
	$completed = count( array_filter( $rec, function( $r ) { return 'success' === $r['status'][1]; } ) );
	$certs     = count( array_filter( $rec, function( $r ) { return ! empty( $r['cert'] ); } ) );
	$spent     = array_sum( array_map( 'floatval', wp_list_pluck( array_filter( $bookings, function( $b ) { return 'paid' === $b['status']; } ), 'total_amount' ) ) );
	$company   = mdv_user_company( $u );
	$is_mgr    = in_array( 'mdv_business_manager', (array) $u->roles, true );
	$team      = $is_mgr ? get_users( array( 'meta_key' => 'mdv_manager_id', 'meta_value' => $u->ID ) ) : array();
	$manager   = intval( get_user_meta( $u->ID, 'mdv_manager_id', true ) );
	$circ      = 2 * M_PI * 62;
	?>
	<div class="wrap igov">
		<hr class="wp-header-end" style="display:none">
		<?php mdv_igov_styles(); ?>
		<p style="margin:10px 0 0;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-learners' ) ); ?>">← <?php esc_html_e( 'All learners & members', 'mdv-safety' ); ?></a></p>

		<section class="igov-hero">
			<div>
				<p class="igov-kicker"><?php echo esc_html( mdv_user_role_label( $u ) . ( $company ? ' · ' . $company : '' ) ); ?></p>
				<h1><?php echo esc_html( $u->display_name ); ?></h1>
				<p><?php echo esc_html( $u->user_email . ' · ' . sprintf( __( 'Member since %s', 'mdv-safety' ), mysql2date( 'j F Y', $u->user_registered ) ) ); ?></p>
				<div class="igov-actions">
					<a class="igov-btn is-gold" href="<?php echo esc_url( get_edit_user_link( $u->ID ) ); ?>"><span class="dashicons dashicons-edit"></span><?php esc_html_e( 'Edit account', 'mdv-safety' ); ?></a>
					<a class="igov-btn" href="mailto:<?php echo esc_attr( $u->user_email ); ?>"><span class="dashicons dashicons-email"></span><?php esc_html_e( 'Email', 'mdv-safety' ); ?></a>
					<?php if ( $manager && get_userdata( $manager ) ) : ?>
						<a class="igov-btn" href="<?php echo esc_url( mdv_admin_learner_url( $manager ) ); ?>"><span class="dashicons dashicons-building"></span><?php echo esc_html( sprintf( __( 'Manager: %s', 'mdv-safety' ), get_userdata( $manager )->display_name ) ); ?></a>
					<?php endif; ?>
				</div>
			</div>
			<div class="igov-ring">
				<svg width="150" height="150" viewBox="0 0 150 150" aria-hidden="true">
					<circle cx="75" cy="75" r="62" fill="none" stroke="rgba(255,255,255,.14)" stroke-width="12"/>
					<circle cx="75" cy="75" r="62" fill="none" stroke="url(#igovGoldU)" stroke-width="12" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( $circ ); ?>" stroke-dashoffset="<?php echo esc_attr( $circ * ( 1 - $avg / 100 ) ); ?>"/>
					<defs><linearGradient id="igovGoldU" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f1d892"/><stop offset="1" stop-color="#c9a24a"/></linearGradient></defs>
				</svg>
				<span class="igov-ring-label"><b><?php echo intval( $avg ); ?>%</b><span><?php esc_html_e( 'Avg progress', 'mdv-safety' ); ?></span></span>
			</div>
		</section>

		<div class="igov-kpis" style="grid-template-columns:repeat(5,minmax(0,1fr));">
			<?php foreach ( array(
				array( 'welcome-learn-more', 'blue', __( 'Enrolled courses', 'mdv-safety' ), count( $rec ) ),
				array( 'yes-alt', 'green', __( 'Completed', 'mdv-safety' ), $completed ),
				array( 'chart-bar', 'navy', __( 'Average quiz mark', 'mdv-safety' ), null === $mark ? '—' : $mark . '%' ),
				array( 'awards', 'gold', __( 'Certificates', 'mdv-safety' ), $certs ),
				array( 'money-alt', 'gold', __( 'Total spent', 'mdv-safety' ), mdv_currency_symbol() . number_format_i18n( $spent, 2 ) ),
			) as $k ) : ?>
				<div class="igov-card igov-kpi">
					<span class="igov-ico is-<?php echo esc_attr( $k[1] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $k[0] ); ?>"></span></span>
					<div><p class="igov-label"><?php echo esc_html( $k[2] ); ?></p><p class="igov-value"><?php echo esc_html( $k[3] ); ?></p></div>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="igov-card" style="margin-bottom:18px;">
			<div class="igov-head"><h2><?php esc_html_e( 'Courses, progress & marks', 'mdv-safety' ); ?></h2></div>
			<?php if ( empty( $rec ) ) : ?>
				<p class="igov-empty"><?php esc_html_e( 'Not enrolled in any course yet.', 'mdv-safety' ); ?></p>
			<?php else : ?>
				<table class="igov-table">
					<thead><tr><th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th><th style="width:220px;"><?php esc_html_e( 'Progress', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Quiz mark', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Result', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Certificate', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Last activity', 'mdv-safety' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $rec as $r ) :
						$tone = 'success' === $r['status'][1] ? 'green' : ( $r['pct'] > 0 ? 'blue' : 'gold' ); ?>
						<tr>
							<td><a href="<?php echo esc_url( get_edit_post_link( $r['id'] ) ); ?>"><?php echo esc_html( $r['title'] ); ?></a><br><span class="igov-sub"><?php echo esc_html( mdv_dash_format_label( $r['format'] ) . ' · ' . $r['source'] . ( $r['session'] ? ' · ' . $r['session'] : '' ) . ( $r['due'] ? ' · ' . sprintf( __( 'due %s', 'mdv-safety' ), mysql2date( 'j M Y', $r['due'] ) ) : '' ) ); ?></span></td>
							<td><div style="display:flex;align-items:center;gap:8px;"><div style="flex:1;"><div class="igov-bar"><span class="is-<?php echo esc_attr( $tone ); ?>" style="width:<?php echo intval( $r['pct'] ); ?>%"></span></div></div><strong style="font-size:12px;"><?php echo intval( $r['pct'] ); ?>%</strong></div><span class="igov-sub"><?php echo esc_html( $r['status'][0] ); ?></span></td>
							<td><strong><?php echo null === $r['score'] ? '—' : intval( $r['score'] ) . '%'; ?></strong></td>
							<td><?php
								if ( null === $r['score'] ) {
									echo '<span class="igov-pill">' . esc_html__( 'Not taken', 'mdv-safety' ) . '</span>';
								} elseif ( $r['passed'] ) {
									echo '<span class="igov-pill is-paid">' . esc_html__( 'Passed', 'mdv-safety' ) . '</span>';
								} else {
									echo '<span class="igov-pill is-sold">' . esc_html__( 'Not passed', 'mdv-safety' ) . '</span>';
								}
							?></td>
							<td><code><?php echo esc_html( $r['cert'] ?: '—' ); ?></code></td>
							<td><span class="igov-sub"><?php echo esc_html( $r['updated'] ? mysql2date( 'j M Y', $r['updated'] ) : '—' ); ?></span></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div class="igov-grid">
			<div class="igov-col">
				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Bookings & receipts', 'mdv-safety' ); ?></h2></div>
					<?php if ( empty( $bookings ) ) : ?>
						<p class="igov-empty"><?php esc_html_e( 'No bookings.', 'mdv-safety' ); ?></p>
					<?php else : ?>
						<table class="igov-table">
							<thead><tr><th><?php esc_html_e( 'Receipt', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Date', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Total', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Status', 'mdv-safety' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $bookings as $b ) : ?>
								<tr>
									<td><code><?php echo esc_html( $b['receipt_number'] ); ?></code></td>
									<td><?php echo esc_html( $b['course_title'] ); ?><br><span class="igov-sub"><?php echo esc_html( $b['session_label'] ); ?></span></td>
									<td><?php echo esc_html( mysql2date( 'j M Y', $b['created_at'] ) ); ?></td>
									<td><strong><?php echo esc_html( ( mdv_allowed_currencies()[ $b['currency'] ?? 'EUR' ] ?? '€' ) . number_format_i18n( floatval( $b['total_amount'] ), 2 ) ); ?></strong></td>
									<td><span class="igov-pill is-<?php echo esc_attr( $b['status'] ); ?>"><?php echo esc_html( ucfirst( $b['status'] ) ); ?></span></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
			<div class="igov-col">
				<div class="igov-card">
					<div class="igov-head"><h2><?php esc_html_e( 'Membership', 'mdv-safety' ); ?></h2></div>
					<?php foreach ( array(
						__( 'Account type', 'mdv-safety' ) => mdv_user_role_label( $u ),
						__( 'Status', 'mdv-safety' )       => __( 'Active', 'mdv-safety' ),
						__( 'Company', 'mdv-safety' )      => $company ?: '—',
						__( 'Department', 'mdv-safety' )   => get_user_meta( $u->ID, 'mdv_department', true ) ?: '—',
						__( 'Member since', 'mdv-safety' ) => mysql2date( 'j M Y', $u->user_registered ),
						__( 'Username', 'mdv-safety' )     => $u->user_login,
					) as $k => $v ) : ?>
						<div class="igov-check is-done" style="justify-content:space-between;color:var(--ink);"><span class="igov-sub"><?php echo esc_html( $k ); ?></span><strong><?php echo esc_html( $v ); ?></strong></div>
					<?php endforeach; ?>
				</div>
				<?php if ( $is_mgr ) : ?>
					<div class="igov-card">
						<div class="igov-head"><h2><?php echo esc_html( sprintf( __( 'Team (%d)', 'mdv-safety' ), count( $team ) ) ); ?></h2></div>
						<?php if ( empty( $team ) ) : ?>
							<p class="igov-empty"><?php esc_html_e( 'No employees added yet.', 'mdv-safety' ); ?></p>
						<?php else :
							foreach ( $team as $e ) :
								$er  = mdv_user_learning_records( $e );
								$ea  = $er ? intval( round( array_sum( wp_list_pluck( $er, 'pct' ) ) / count( $er ) ) ) : 0; ?>
								<div class="igov-setup-row">
									<div><a href="<?php echo esc_url( mdv_admin_learner_url( $e->ID ) ); ?>"><?php echo esc_html( $e->display_name ); ?></a><small><?php echo esc_html( sprintf( _n( '%d course', '%d courses', count( $er ), 'mdv-safety' ), count( $er ) ) ); ?></small></div>
									<div class="igov-bar"><span class="is-<?php echo $ea >= 80 ? 'green' : 'blue'; ?>" style="width:<?php echo intval( $ea ); ?>%"></span></div>
									<em><?php echo intval( $ea ); ?>%</em>
								</div>
							<?php endforeach;
						endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}
