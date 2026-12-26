<?php
/**
 * Business / Manager Portal, Course Player & Exact I&G Section / Page Renderers (Full Elementor Parity)
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registered on theme activation (see functions.php).
 */
function mdv_register_custom_roles() {
	add_role( 'mdv_business_manager', __( 'Business Manager', 'mdv-safety' ), array( 'read' => true ) );
	add_role( 'mdv_employee', __( 'Company Employee', 'mdv-safety' ), array( 'read' => true ) );
}

/**
 * Render Pre-Recorded Course Video Player + Automatic Quiz UI (never leaks correct answers to DOM).
 */
function mdv_render_course_player_ui( $course_id, $lessons = array(), $quiz = array() ) {
	if ( empty( $lessons ) ) {
		$lessons = get_post_meta( $course_id, '_mdv_lessons', true ) ?: array();
	}
	if ( empty( $quiz ) ) {
		$quiz = get_post_meta( $course_id, '_mdv_quiz', true ) ?: array();
	}

	if ( ! mdv_user_has_course_access( $course_id ) ) {
		return mdv_render_course_player_locked( $course_id, $lessons );
	}

	$quiz_public = array();
	foreach ( $quiz as $q ) {
		$quiz_public[] = array(
			'question' => $q['question'] ?? '',
			'options'  => $q['options'] ?? array(),
		);
	}

	$user_id   = get_current_user_id();
	$completed = array();
	$progress  = 0;
	$quiz_pass = 0;

	if ( $user_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mdv_progress WHERE user_id = %d AND course_id = %d", $user_id, $course_id ), ARRAY_A );
		if ( $row ) {
			$completed = json_decode( (string) $row['completed_lessons'], true ) ?: array();
			$progress  = intval( $row['progress_percent'] );
			$quiz_pass = intval( $row['quiz_passed'] );
		}
	}

	ob_start();
	?>
	<div class="mdv-player-shell" data-course-id="<?php echo intval( $course_id ); ?>" data-lessons="<?php echo esc_attr( wp_json_encode( $lessons ) ); ?>" data-quiz="<?php echo esc_attr( wp_json_encode( $quiz_public ) ); ?>" data-completed="<?php echo esc_attr( wp_json_encode( $completed ) ); ?>">
		<div class="mdv-player-header">
			<div>
				<span style="font-size:0.78rem;color:var(--ig-muted-fg);"><?php esc_html_e( 'Automatic Progress Tracking', 'mdv-safety' ); ?></span>
				<h3 id="mdv-active-lesson-title" style="margin:4px 0 0;font-size:1.125rem;"><?php echo esc_html( $lessons[0]['title'] ?? __( 'Course Module 1', 'mdv-safety' ) ); ?></h3>
			</div>
			<div style="text-align:right;">
				<strong id="mdv-progress-label" style="font-variant-numeric:tabular-nums;font-size:0.95rem;"><?php echo intval( $progress ); ?>% <?php esc_html_e( 'Completed', 'mdv-safety' ); ?></strong>
				<div class="mdv-progress-track"><div id="mdv-progress-bar" class="mdv-progress-fill" style="width:<?php echo intval( $progress ); ?>%;"></div></div>
			</div>
		</div>

		<div class="mdv-player-grid">
			<div>
				<video id="mdv-lesson-video" controls playsinline style="width:100%;border-radius:var(--ig-radius-lg);background:var(--ig-navy);aspect-ratio:16/9;">
					<source src="<?php echo esc_url( $lessons[0]['videoUrl'] ?? '' ); ?>" type="video/mp4">
				</video>
				<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:0.75rem;margin-top:0.85rem;">
					<span style="font-size:0.82rem;color:var(--ig-muted-fg);"><?php esc_html_e( 'Lesson marks complete automatically at video end, or click below:', 'mdv-safety' ); ?></span>
					<button type="button" class="mdv-btn mdv-btn-gold" id="mdv-mark-complete-btn"><?php esc_html_e( 'Complete Lesson', 'mdv-safety' ); ?></button>
				</div>
			</div>

			<div class="mdv-lesson-list">
				<h4 style="margin:0 0 0.5rem;font-size:0.9rem;"><?php esc_html_e( 'Course Modules', 'mdv-safety' ); ?></h4>
				<?php foreach ( $lessons as $idx => $lesson ) :
					$is_done = in_array( $lesson['id'], $completed, true );
					?>
					<button type="button" class="mdv-lesson-item <?php echo 0 === $idx ? 'is-active' : ''; ?> <?php echo $is_done ? 'is-done' : ''; ?>" data-index="<?php echo intval( $idx ); ?>" data-lesson-id="<?php echo esc_attr( $lesson['id'] ); ?>">
						<span><?php echo esc_html( ( $idx + 1 ) . '. ' . $lesson['title'] ); ?></span>
						<span style="font-size:0.78rem;color:var(--ig-muted-fg);"><?php echo esc_html( $lesson['duration'] ?? '10:00' ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
		</div>

		<div id="mdv-quiz-panel" class="mdv-quiz-box" style="<?php echo $progress >= 100 ? '' : 'display:none;'; ?>">
			<h3 style="margin:0 0 0.4rem;"><?php esc_html_e( 'Post-Course Certification Quiz', 'mdv-safety' ); ?></h3>
			<p style="font-size:0.875rem;color:var(--ig-muted-fg);margin:0 0 1.15rem;"><?php esc_html_e( 'All modules completed. Score 70% or higher to receive your compliance certificate.', 'mdv-safety' ); ?></p>
			<div id="mdv-quiz-questions"></div>
			<button type="button" id="mdv-submit-quiz-btn" class="mdv-btn mdv-btn-primary" style="margin-top:1rem;"><?php esc_html_e( 'Submit Quiz Answers', 'mdv-safety' ); ?></button>
			<div id="mdv-quiz-result" style="margin-top:0.9rem;">
				<?php if ( $quiz_pass ) : ?>
					<p style="color:var(--ig-success);font-weight:600;"><?php esc_html_e( 'Passed! Certification recorded on your company profile.', 'mdv-safety' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Locked player shown to visitors who have not booked / been assigned the course.
 * Same shell & lesson-list styling as the real player, but no video URLs are output.
 */
function mdv_render_course_player_locked( $course_id, $lessons ) {
	$login_url = home_url( '/login/' );
	ob_start();
	?>
	<div class="mdv-player-shell is-locked">
		<div class="mdv-player-header">
			<div>
				<span style="font-size:0.78rem;color:var(--ig-muted-fg);"><?php esc_html_e( 'Course content locked', 'mdv-safety' ); ?></span>
				<h3 style="margin:4px 0 0;font-size:1.125rem;"><?php echo esc_html( get_the_title( $course_id ) ); ?></h3>
			</div>
		</div>
		<div class="mdv-player-grid">
			<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:0.85rem;border-radius:var(--ig-radius-lg);background:var(--ig-navy);color:#fff;aspect-ratio:16/9;padding:1.5rem;">
				<span style="display:inline-flex;color:var(--ig-gold);"><?php echo mdv_icon( 'play-circle' ); ?></span>
				<p style="margin:0;max-width:26rem;font-size:0.95rem;">
					<?php
					echo is_user_logged_in()
						? esc_html__( 'Book this course to unlock the video modules and certification quiz.', 'mdv-safety' )
						: esc_html__( 'Already booked? Sign in with the email you used at checkout. New here? Book the course to unlock the modules.', 'mdv-safety' );
					?>
				</p>
				<div style="display:flex;gap:0.6rem;flex-wrap:wrap;justify-content:center;">
					<?php if ( is_singular( 'hs_course' ) ) : ?>
						<a href="#ig-single-booking-widget" class="mdv-btn mdv-btn-gold"><?php esc_html_e( 'Book this course', 'mdv-safety' ); ?></a>
					<?php else : ?>
						<a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>" class="mdv-btn mdv-btn-gold"><?php esc_html_e( 'Book this course', 'mdv-safety' ); ?></a>
					<?php endif; ?>
					<?php if ( ! is_user_logged_in() ) : ?>
						<a href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( get_permalink( $course_id ) ), $login_url ) ); ?>" class="mdv-btn mdv-btn-outline" style="background:#fff;"><?php esc_html_e( 'Sign in', 'mdv-safety' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
			<div class="mdv-lesson-list">
				<h4 style="margin:0 0 0.5rem;font-size:0.9rem;"><?php esc_html_e( 'Course Modules', 'mdv-safety' ); ?></h4>
				<?php foreach ( (array) $lessons as $idx => $lesson ) : ?>
					<div class="mdv-lesson-item" aria-disabled="true" style="cursor:default;opacity:0.8;">
						<span><?php echo esc_html( ( $idx + 1 ) . '. ' . ( $lesson['title'] ?? '' ) ); ?></span>
						<span style="font-size:0.78rem;color:var(--ig-muted-fg);"><?php echo esc_html( $lesson['duration'] ?? '' ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Business Manager Account & Employee Database Portal (+ /businesses Features)
 */
function mdv_render_business_portal( $args = array() ) {
	$default_features = array(
		array( 'icon' => 'user-plus', 'title' => 'Add & invite employees', 'desc' => 'Build your team directory in minutes.' ),
		array( 'icon' => 'clipboard-check', 'title' => 'Assign training', 'desc' => 'Choose courses and sessions for anyone on your team.' ),
		array( 'icon' => 'chart-column', 'title' => 'Track compliance', 'desc' => "See who's completed, in progress or overdue." ),
		array( 'icon' => 'file-text', 'title' => 'Invoices & records', 'desc' => 'Billing history and training records, always to hand.' ),
		array( 'icon' => 'building', 'title' => 'On-site delivery', 'desc' => 'We can train your team at your premises.' ),
		array( 'icon' => 'users', 'title' => 'Group pricing', 'desc' => 'Tailored rates for larger teams.' ),
	);
	$a = wp_parse_args( $args, array(
		'hero_kicker' => 'FOR BUSINESSES',
		'hero_title'  => "One platform. Your entire team's training.",
		'hero_sub'    => 'Register a company account, assign courses to employees and monitor progress — all from a single dashboard.',
		'features'    => $default_features,
		'cta1_text'   => 'Create a business account',
		'cta2_text'   => 'Preview the business portal',
		'cta3_text'   => 'Request a quote',
	) );

	ob_start();
	$current_user = wp_get_current_user();
	$is_logged_in = is_user_logged_in();
	$company_name = $is_logged_in ? get_user_meta( $current_user->ID, 'mdv_company_name', true ) : '';

	$courses = get_posts( array(
		'post_type'      => 'hs_course',
		'posts_per_page' => -1,
		'post_status'    => 'publish',
	) );
	?>
	<section class="ig-page-hero">
		<div class="mdv-container">
			<p class="ig-eyebrow"><?php echo esc_html( $a['hero_kicker'] ); ?></p>
			<h1 class="ig-page-hero-title"><?php echo esc_html( $a['hero_title'] ); ?></h1>
			<div class="ig-page-hero-sub"><?php echo esc_html( $a['hero_sub'] ); ?></div>
		</div>
	</section>

	<section class="ig-section">
		<div class="mdv-container">
			<div style="display:flex;flex-wrap:wrap;gap:0.75rem;margin-bottom:2.5rem;">
				<a href="<?php echo esc_url( $is_logged_in ? mdv_account_url_for_user( $current_user ) : add_query_arg( 'tab', 'business', home_url( '/login/' ) ) ); ?>" class="mdv-btn mdv-btn-primary"><?php echo esc_html( $a['cta1_text'] ); ?></a>
				<a href="<?php echo esc_url( $is_logged_in ? home_url( '/business/' ) : '#mdv-portal-preview' ); ?>" class="mdv-btn mdv-btn-outline"><?php echo esc_html( $a['cta2_text'] ); ?></a>
				<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="mdv-btn mdv-btn-outline"><?php echo esc_html( $a['cta3_text'] ); ?></a>
			</div>
			<div class="ig-why-grid" style="gap:1.25rem;">
				<?php foreach ( $a['features'] as $feat ) : ?>
					<div class="ig-card-surface ig-why-card">
						<div class="ig-gold-tile"><?php echo mdv_icon( $feat['icon'] ?? 'users' ); ?></div>
						<h3 class="ig-feature-title"><?php echo esc_html( $feat['title'] ?? '' ); ?></h3>
						<p class="ig-feature-desc"><?php echo esc_html( $feat['desc'] ?? '' ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<?php if ( ! $is_logged_in ) : ?>
		<section class="ig-section ig-section-secondary" id="mdv-portal-preview" style="padding:3rem 0;">
			<div class="mdv-container">
				<div class="ig-section-header" style="margin-bottom:1.5rem;">
					<p class="ig-eyebrow"><?php esc_html_e( 'LIVE PORTAL PREVIEW', 'mdv-safety' ); ?></p>
					<h2 class="ig-section-title" style="font-size:clamp(1.5rem,2.5vw,2rem);"><?php esc_html_e( 'Inside the Business Manager Dashboard', 'mdv-safety' ); ?></h2>
					<p class="ig-section-sub"><?php esc_html_e( 'Preview how your team directory, course assignments, compliance progress, and VAT receipts appear once signed in.', 'mdv-safety' ); ?></p>
				</div>
				<div class="ig-team-card">
					<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:0.75rem;">
						<strong style="font-size:1rem;color:var(--ig-navy);"><?php esc_html_e( 'Sample Company — Team Overview', 'mdv-safety' ); ?></strong>
						<span class="ig-compliant-pill"><?php esc_html_e( '82% compliant', 'mdv-safety' ); ?></span>
					</div>
					<div class="ig-kpi-trio">
						<div class="ig-kpi-box"><strong>24</strong><span><?php esc_html_e( 'Employees', 'mdv-safety' ); ?></span></div>
						<div class="ig-kpi-box"><strong>11</strong><span><?php esc_html_e( 'In progress', 'mdv-safety' ); ?></span></div>
						<div class="ig-kpi-box"><strong>3</strong><span><?php esc_html_e( 'Need attention', 'mdv-safety' ); ?></span></div>
					</div>
					<div class="ig-team-rows">
						<div class="ig-team-row">
							<div class="ig-team-person"><span class="ig-avatar-circle">SK</span><div><strong style="font-size:0.875rem;color:var(--ig-navy);display:block;">Sarah Khan</strong><span style="font-size:0.75rem;color:var(--ig-muted-fg);">Fire Safety Awareness</span></div></div>
							<div class="ig-progress-inline"><div class="ig-mini-track"><div class="ig-mini-fill is-complete" style="width:100%;"></div></div><span style="font-size:0.78rem;font-weight:700;color:var(--ig-navy);">100%</span></div>
						</div>
						<div class="ig-team-row">
							<div class="ig-team-person"><span class="ig-avatar-circle">JP</span><div><strong style="font-size:0.875rem;color:var(--ig-navy);display:block;">James Patel</strong><span style="font-size:0.75rem;color:var(--ig-muted-fg);">Emergency First Aid at Work</span></div></div>
							<div class="ig-progress-inline"><div class="ig-mini-track"><div class="ig-mini-fill" style="width:60%;"></div></div><span style="font-size:0.78rem;font-weight:700;color:var(--ig-navy);">60%</span></div>
						</div>
						<div class="ig-team-row">
							<div class="ig-team-person"><span class="ig-avatar-circle">AD</span><div><strong style="font-size:0.875rem;color:var(--ig-navy);display:block;">Amira Doyle</strong><span style="font-size:0.75rem;color:var(--ig-muted-fg);">Risk Assessment Essentials</span></div></div>
							<div class="ig-progress-inline"><div class="ig-mini-track"><div class="ig-mini-fill" style="width:25%;"></div></div><span style="font-size:0.78rem;font-weight:700;color:var(--ig-navy);">25%</span></div>
						</div>
					</div>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_business_portal', function() { return mdv_render_business_portal(); } );

/* =========================================================================
   EXACT I&G HOME SECTION RENDERERS (shared by Shortcodes & Elementor)
   ========================================================================= */

function mdv_render_hero_section( $args = array() ) {
	$courses_url = get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' );
	$a = wp_parse_args( $args, array(
		'title'              => 'Initiative to Grow',
		'gold_sub'           => 'Building Skills. Creating Opportunities.',
		'subtitle'           => 'Discover professional Health & Safety courses designed for individuals and businesses. Learn online, attend live sessions or train in person — all from one simple platform.',
		'cta_text'           => 'Explore Courses',
		'cta_url'            => $courses_url,
		'secondary_cta_text' => 'Training for Businesses',
		'secondary_cta_url'  => home_url( '/business-portal/' ),
		'stat1_val'          => '40+',
		'stat1_label'        => 'Courses*',
		'stat2_val'          => '5,000+',
		'stat2_label'        => 'Learners*',
		'stat3_val'          => '98%',
		'stat3_label'        => 'Satisfaction*',
		'footnote'           => '*Placeholder figures — to be verified.',
		'image'              => MDV_THEME_URI . '/assets/images/ig_hero_training.jpg',
	) );
	ob_start();
	?>
	<section class="ig-hero-wrap">
		<div class="mdv-container ig-hero-grid">
			<div>
				<h1 class="ig-hero-title">
					<?php echo esc_html( $a['title'] ); ?>
					<span class="ig-hero-gold"><?php echo esc_html( $a['gold_sub'] ); ?></span>
				</h1>
				<p class="ig-hero-sub"><?php echo esc_html( $a['subtitle'] ); ?></p>
				<div class="ig-hero-actions">
					<a href="<?php echo esc_url( $a['cta_url'] ); ?>" class="mdv-btn mdv-btn-primary">
						<span><?php echo esc_html( trim( str_replace( '→', '', $a['cta_text'] ) ) ); ?></span>
						<?php echo mdv_icon( 'arrow-right' ); ?>
					</a>
					<a href="<?php echo esc_url( $a['secondary_cta_url'] ); ?>" class="mdv-btn mdv-btn-outline">
						<?php echo esc_html( $a['secondary_cta_text'] ); ?>
					</a>
				</div>
				<dl class="ig-hero-stats">
					<div><dt class="ig-stat-val"><?php echo esc_html( $a['stat1_val'] ); ?></dt><dd class="ig-stat-label" style="margin:0;"><?php echo esc_html( $a['stat1_label'] ); ?></dd></div>
					<div><dt class="ig-stat-val"><?php echo esc_html( $a['stat2_val'] ); ?></dt><dd class="ig-stat-label" style="margin:0;"><?php echo esc_html( $a['stat2_label'] ); ?></dd></div>
					<div><dt class="ig-stat-val"><?php echo esc_html( $a['stat3_val'] ); ?></dt><dd class="ig-stat-label" style="margin:0;"><?php echo esc_html( $a['stat3_label'] ); ?></dd></div>
				</dl>
				<?php if ( ! empty( $a['footnote'] ) ) : ?>
					<p class="ig-hero-footnote"><?php echo esc_html( $a['footnote'] ); ?></p>
				<?php endif; ?>
			</div>
			<div class="ig-hero-media-wrap">
				<div class="ig-hero-halo" aria-hidden="true"></div>
				<div class="ig-hero-media">
					<img src="<?php echo esc_url( $a['image'] ); ?>" alt="<?php echo esc_attr( $a['title'] ); ?>">
				</div>
			</div>
		</div>
	</section>
	<div class="mdv-container ig-search-wrap">
		<form class="ig-search-bar" action="<?php echo esc_url( $courses_url ); ?>" method="get">
			<div class="ig-search-input-box">
				<?php echo mdv_icon( 'search' ); ?>
				<input type="text" name="kw" placeholder="<?php esc_attr_e( 'Search by course name or keyword', 'mdv-safety' ); ?>" aria-label="<?php esc_attr_e( 'Search by course name or keyword', 'mdv-safety' ); ?>">
			</div>
			<select name="format" aria-label="<?php esc_attr_e( 'Training type', 'mdv-safety' ); ?>">
				<option value="all"><?php esc_html_e( 'All training types', 'mdv-safety' ); ?></option>
				<option value="face_to_face"><?php esc_html_e( 'Face-to-Face', 'mdv-safety' ); ?></option>
				<option value="live_online"><?php esc_html_e( 'Live Online', 'mdv-safety' ); ?></option>
				<option value="pre_recorded"><?php esc_html_e( 'Pre-Recorded', 'mdv-safety' ); ?></option>
			</select>
			<select name="cat" aria-label="<?php esc_attr_e( 'Course category', 'mdv-safety' ); ?>">
				<option value=""><?php esc_html_e( 'All categories', 'mdv-safety' ); ?></option>
				<?php foreach ( mdv_course_category_choices() as $cat_key => $cat_label ) : ?>
					<option value="<?php echo esc_attr( $cat_key ); ?>"><?php echo esc_html( $cat_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="mdv-btn mdv-btn-gold"><?php esc_html_e( 'Search Courses', 'mdv-safety' ); ?></button>
		</form>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_hero_section', function( $atts ) {
	return mdv_render_hero_section( shortcode_atts( array(
		'title'    => 'Initiative to Grow',
		'gold_sub' => 'Building Skills. Creating Opportunities.',
		'subtitle' => 'Discover professional Health & Safety courses designed for individuals and businesses. Learn online, attend live sessions or train in person — all from one simple platform.',
		'cta_text' => 'Explore Courses',
		'cta_url'  => get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' ),
		'image'    => MDV_THEME_URI . '/assets/images/ig_hero_training.jpg',
	), $atts ) );
} );

function mdv_render_training_formats( $args = array() ) {
	$courses_url = get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' );
	$a = wp_parse_args( $args, array(
		'section_kicker' => 'CHOOSE HOW YOU LEARN',
		'section_title'  => 'Training that fits around you',
		'section_sub'    => 'Three flexible formats, one simple platform.',
		'card1_img'      => MDV_THEME_URI . '/assets/images/ig_hero_classroom.jpg',
		'card1_title'    => 'Face-to-Face Training',
		'card1_desc'     => 'Practical, instructor-led training delivered in person.',
		'card2_img'      => MDV_THEME_URI . '/assets/images/ig_online.jpg',
		'card2_title'    => 'Live Online Training',
		'card2_desc'     => 'Join interactive training sessions from wherever you are.',
		'card3_img'      => MDV_THEME_URI . '/assets/images/ig_recorded.jpg',
		'card3_title'    => 'Pre-Recorded Training',
		'card3_desc'     => 'Learn at your own pace, whenever it suits you.',
	) );
	ob_start();
	?>
	<section class="ig-section">
		<div class="mdv-container">
			<div class="ig-section-header">
				<p class="ig-eyebrow"><?php echo esc_html( $a['section_kicker'] ); ?></p>
				<h2 class="ig-section-title"><?php echo esc_html( $a['section_title'] ); ?></h2>
				<p class="ig-section-sub"><?php echo esc_html( $a['section_sub'] ); ?></p>
			</div>

			<div class="ig-formats-grid">
				<article class="ig-format-card">
					<img src="<?php echo esc_url( $a['card1_img'] ); ?>" alt="<?php echo esc_attr( $a['card1_title'] ); ?>" loading="lazy">
					<div class="ig-format-content">
						<span class="ig-gold-icon-circle"><?php echo mdv_icon( 'users' ); ?></span>
						<h3 class="ig-format-title"><?php echo esc_html( $a['card1_title'] ); ?></h3>
						<p class="ig-format-desc"><?php echo esc_html( $a['card1_desc'] ); ?></p>
						<a href="<?php echo esc_url( add_query_arg( 'format', 'face_to_face', $courses_url ) ); ?>" class="ig-format-link">
							<span><?php esc_html_e( 'View Courses', 'mdv-safety' ); ?></span>
							<?php echo mdv_icon( 'arrow-right' ); ?>
						</a>
					</div>
				</article>
				<article class="ig-format-card">
					<img src="<?php echo esc_url( $a['card2_img'] ); ?>" alt="<?php echo esc_attr( $a['card2_title'] ); ?>" loading="lazy">
					<div class="ig-format-content">
						<span class="ig-gold-icon-circle"><?php echo mdv_icon( 'video' ); ?></span>
						<h3 class="ig-format-title"><?php echo esc_html( $a['card2_title'] ); ?></h3>
						<p class="ig-format-desc"><?php echo esc_html( $a['card2_desc'] ); ?></p>
						<a href="<?php echo esc_url( add_query_arg( 'format', 'live_online', $courses_url ) ); ?>" class="ig-format-link">
							<span><?php esc_html_e( 'Explore Live Sessions', 'mdv-safety' ); ?></span>
							<?php echo mdv_icon( 'arrow-right' ); ?>
						</a>
					</div>
				</article>
				<article class="ig-format-card">
					<img src="<?php echo esc_url( $a['card3_img'] ); ?>" alt="<?php echo esc_attr( $a['card3_title'] ); ?>" loading="lazy">
					<div class="ig-format-content">
						<span class="ig-gold-icon-circle"><?php echo mdv_icon( 'monitor-play' ); ?></span>
						<h3 class="ig-format-title"><?php echo esc_html( $a['card3_title'] ); ?></h3>
						<p class="ig-format-desc"><?php echo esc_html( $a['card3_desc'] ); ?></p>
						<a href="<?php echo esc_url( add_query_arg( 'format', 'pre_recorded', $courses_url ) ); ?>" class="ig-format-link">
							<span><?php esc_html_e( 'Start Learning', 'mdv-safety' ); ?></span>
							<?php echo mdv_icon( 'arrow-right' ); ?>
						</a>
					</div>
				</article>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_training_formats', function() { return mdv_render_training_formats(); } );

function mdv_render_course_catalog( $args = array() ) {
	$a = wp_parse_args( $args, array(
		'section_kicker' => 'POPULAR COURSES',
		'section_title'  => 'Most-booked training',
		'section_sub'    => 'Sample courses shown for demonstration — final course details to be supplied.',
		'posts_count'    => 6,
	) );
	$courses = new WP_Query( array(
		'post_type'      => 'hs_course',
		'posts_per_page' => intval( $a['posts_count'] ),
		'post_status'    => 'publish',
	) );
	ob_start();
	?>
	<section class="ig-section ig-section-secondary">
		<div class="mdv-container">
			<div class="ig-section-header">
				<p class="ig-eyebrow"><?php echo esc_html( $a['section_kicker'] ); ?></p>
				<h2 class="ig-section-title"><?php echo esc_html( $a['section_title'] ); ?></h2>
				<p class="ig-section-sub"><?php echo esc_html( $a['section_sub'] ); ?></p>
			</div>

			<div class="mdv-filter-tabs" id="ig-home-filter-tabs">
				<button type="button" class="mdv-filter-tab is-active" data-format="all"><?php esc_html_e( 'All', 'mdv-safety' ); ?></button>
				<button type="button" class="mdv-filter-tab" data-format="face_to_face"><?php esc_html_e( 'Face-to-Face', 'mdv-safety' ); ?></button>
				<button type="button" class="mdv-filter-tab" data-format="live_online"><?php esc_html_e( 'Live Online', 'mdv-safety' ); ?></button>
				<button type="button" class="mdv-filter-tab" data-format="pre_recorded"><?php esc_html_e( 'Pre-Recorded', 'mdv-safety' ); ?></button>
			</div>

			<div class="mdv-course-grid" id="ig-home-course-grid">
				<?php
				if ( $courses->have_posts() ) {
					while ( $courses->have_posts() ) {
						$courses->the_post();
						echo mdv_render_course_card( get_the_ID() );
					}
					wp_reset_postdata();
				}
				?>
			</div>

			<div style="text-align:center;margin-top:2.5rem;">
				<a href="<?php echo esc_url( get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' ) ); ?>" class="mdv-btn mdv-btn-primary">
					<span><?php esc_html_e( 'View all courses', 'mdv-safety' ); ?></span>
					<?php echo mdv_icon( 'arrow-right' ); ?>
				</a>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_course_catalog', function() { return mdv_render_course_catalog(); } );

function mdv_render_how_it_works( $args = array() ) {
	$a = wp_parse_args( $args, array(
		'kicker'   => 'HOW IT WORKS',
		'title'    => 'From search to certificate in four steps',
		's1_title' => 'Find Your Course',
		's1_desc'  => 'Search by topic, format or category.',
		's2_title' => 'Book & Register',
		's2_desc'  => 'Choose a date and pay securely online.',
		's3_title' => 'Complete Your Training',
		's3_desc'  => 'Attend in person, live online or on demand.',
		's4_title' => 'Track Your Progress',
		's4_desc'  => 'See progress and certificates in your dashboard.',
	) );
	$steps = array(
		array( 'STEP 1', 'search', $a['s1_title'], $a['s1_desc'] ),
		array( 'STEP 2', 'credit-card', $a['s2_title'], $a['s2_desc'] ),
		array( 'STEP 3', 'graduation-cap', $a['s3_title'], $a['s3_desc'] ),
		array( 'STEP 4', 'chart-line', $a['s4_title'], $a['s4_desc'] ),
	);
	ob_start();
	?>
	<section id="how-it-works" class="ig-section">
		<div class="mdv-container">
			<div class="ig-section-header">
				<p class="ig-eyebrow"><?php echo esc_html( $a['kicker'] ); ?></p>
				<h2 class="ig-section-title"><?php echo esc_html( $a['title'] ); ?></h2>
			</div>
			<ol class="ig-steps-grid">
				<?php foreach ( $steps as $st ) : ?>
					<li class="ig-step-item">
						<div class="ig-step-icon"><?php echo mdv_icon( $st[1] ); ?></div>
						<div class="ig-step-kicker"><?php echo esc_html( $st[0] ); ?></div>
						<h3 style="font-size:1rem;font-weight:700;margin:0.4rem 0 0.35rem;"><?php echo esc_html( $st[2] ); ?></h3>
						<p style="font-size:0.875rem;color:var(--ig-muted-fg);margin:0;"><?php echo esc_html( $st[3] ); ?></p>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_how_it_works', function() { return mdv_render_how_it_works(); } );

function mdv_render_trust_section( $args = array() ) {
	$default_bullets = array(
		array( 'text' => 'Manage employee profiles' ),
		array( 'text' => 'Assign training courses' ),
		array( 'text' => 'Monitor completion' ),
		array( 'text' => 'Track upcoming training' ),
		array( 'text' => 'Centralise employee learning records' ),
	);
	$default_team = array(
		array( 'initials' => 'SK', 'name' => 'Sarah Khan', 'course' => 'Fire Safety', 'pct' => 100 ),
		array( 'initials' => 'JP', 'name' => 'James Patel', 'course' => 'First Aid', 'pct' => 60 ),
		array( 'initials' => 'AD', 'name' => 'Amira Doyle', 'course' => 'Manual Handling', 'pct' => 25 ),
		array( 'initials' => 'TR', 'name' => 'Tom Reid', 'course' => 'COSHH', 'pct' => 0 ),
	);
	$a = wp_parse_args( $args, array(
		'kicker'           => 'FOR BUSINESSES',
		'title'            => "One Platform. Your Entire Team's Training.",
		'description'      => 'Manage employee training, assign courses and monitor progress through one centralised business dashboard.',
		'button_text'      => 'Explore Business Training',
		'bullets'          => $default_bullets,
		'card_title'       => 'Team overview',
		'compliance_badge' => '82% compliant',
		'kpi1_val'         => '24',
		'kpi1_label'       => 'Employees',
		'kpi2_val'         => '11',
		'kpi2_label'       => 'In progress',
		'kpi3_val'         => '3',
		'kpi3_label'       => 'Need attention',
		'team_rows'        => $default_team,
	) );
	ob_start();
	?>
	<section class="ig-business-band">
		<div class="mdv-container mdv-two-col" style="align-items:center;gap:3rem;">
			<div>
				<p class="ig-eyebrow" style="color:var(--ig-gold);"><?php echo esc_html( $a['kicker'] ); ?></p>
				<h2 style="font-size:clamp(1.85rem,3.2vw,2.5rem);font-weight:800;margin:0.55rem 0 0.85rem;"><?php echo esc_html( $a['title'] ); ?></h2>
				<p style="color:oklch(97% 0.01 255 / 0.82);font-size:1rem;margin:0;"><?php echo esc_html( $a['description'] ); ?></p>
				<ul class="ig-check-list">
					<?php foreach ( $a['bullets'] as $b ) : ?>
						<li><?php echo mdv_icon( 'circle-check' ); ?> <span><?php echo esc_html( is_array( $b ) ? ( $b['text'] ?? '' ) : $b ); ?></span></li>
					<?php endforeach; ?>
				</ul>
				<a href="<?php echo esc_url( home_url( '/business-portal/' ) ); ?>" class="mdv-btn mdv-btn-gold">
					<span><?php echo esc_html( trim( str_replace( '→', '', $a['button_text'] ) ) ); ?></span>
					<?php echo mdv_icon( 'arrow-right' ); ?>
				</a>
			</div>

			<div class="ig-team-card">
				<div style="display:flex;justify-content:space-between;align-items:center;">
					<strong style="font-size:0.95rem;color:var(--ig-navy);"><?php echo esc_html( $a['card_title'] ); ?></strong>
					<span class="ig-compliant-pill"><?php echo esc_html( $a['compliance_badge'] ); ?></span>
				</div>
				<div class="ig-kpi-trio">
					<div class="ig-kpi-box"><strong><?php echo esc_html( $a['kpi1_val'] ); ?></strong><span><?php echo esc_html( $a['kpi1_label'] ); ?></span></div>
					<div class="ig-kpi-box"><strong><?php echo esc_html( $a['kpi2_val'] ); ?></strong><span><?php echo esc_html( $a['kpi2_label'] ); ?></span></div>
					<div class="ig-kpi-box"><strong><?php echo esc_html( $a['kpi3_val'] ); ?></strong><span><?php echo esc_html( $a['kpi3_label'] ); ?></span></div>
				</div>
				<div class="ig-team-rows">
					<?php foreach ( $a['team_rows'] as $member ) :
						$pct = intval( $member['pct'] ?? 0 );
						?>
						<div class="ig-team-row">
							<div class="ig-team-person">
								<span class="ig-avatar-circle"><?php echo esc_html( $member['initials'] ?? 'TM' ); ?></span>
								<div>
									<strong style="font-size:0.875rem;color:var(--ig-navy);display:block;line-height:1.25;"><?php echo esc_html( $member['name'] ?? '' ); ?></strong>
									<span style="font-size:0.75rem;color:var(--ig-muted-fg);"><?php echo esc_html( $member['course'] ?? '' ); ?></span>
								</div>
							</div>
							<div class="ig-progress-inline">
								<div class="ig-mini-track">
									<div class="ig-mini-fill <?php echo $pct >= 100 ? 'is-complete' : ''; ?>" style="width:<?php echo intval( $pct ); ?>%;"></div>
								</div>
								<span style="font-size:0.78rem;font-weight:700;color:var(--ig-navy);min-width:2.3rem;text-align:right;font-variant-numeric:tabular-nums;"><?php echo intval( $pct ); ?>%</span>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_trust_section', function() { return mdv_render_trust_section(); } );

function mdv_render_why_academy( $args = array() ) {
	$default_cards = array(
		array( 'icon' => 'shield-check', 'title' => 'Professional Training', 'desc' => 'Delivered by experienced, qualified trainers.' ),
		array( 'icon' => 'laptop', 'title' => 'Flexible Learning Options', 'desc' => 'In person, live online or self-paced.' ),
		array( 'icon' => 'book-open', 'title' => 'Simple Online Booking', 'desc' => 'Find, book and pay in a few clicks.' ),
		array( 'icon' => 'credit-card', 'title' => 'Secure Online Payments', 'desc' => 'Card and Google Pay via secure checkout.' ),
		array( 'icon' => 'chart-column', 'title' => 'Training Progress Tracking', 'desc' => 'Progress, history and certificates in one place.' ),
		array( 'icon' => 'briefcase', 'title' => 'Dedicated Business Solutions', 'desc' => 'Team accounts, assignments and reporting.' ),
	);
	$a = wp_parse_args( $args, array(
		'kicker' => 'WHY I&G TRAINING ACADEMY',
		'title'  => 'Built around your growth',
		'cards'  => $default_cards,
	) );
	ob_start();
	?>
	<section id="why-academy" class="ig-section">
		<div class="mdv-container">
			<div class="ig-section-header">
				<p class="ig-eyebrow"><?php echo esc_html( $a['kicker'] ); ?></p>
				<h2 class="ig-section-title"><?php echo esc_html( $a['title'] ); ?></h2>
			</div>
			<div class="ig-why-grid">
				<?php foreach ( $a['cards'] as $card ) : ?>
					<div class="ig-card-surface ig-why-card">
						<div class="ig-why-icon"><?php echo mdv_icon( $card['icon'] ?? 'shield-check' ); ?></div>
						<h3 style="font-size:1.05rem;font-weight:700;margin:0 0 0.4rem;"><?php echo esc_html( $card['title'] ?? '' ); ?></h3>
						<p style="font-size:0.875rem;color:var(--ig-muted-fg);margin:0;"><?php echo esc_html( $card['desc'] ?? '' ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_why_academy', function() { return mdv_render_why_academy(); } );

function mdv_render_testimonials_logos( $args = array() ) {
	if ( ! apply_filters( 'mdv_show_testimonials_logos', false ) ) {
		return '';
	}
	$a = wp_parse_args( $args, array(
		'slides' => array(
			array(
				'quote'  => '"Booking was effortless and the trainer made first aid genuinely engaging."',
				'author' => 'Sample learner · Office Manager (placeholder)',
			),
			array(
				'quote'  => '"We trained 30 staff and tracked everything from one dashboard. A huge time saver."',
				'author' => 'Sample client · HR Director (placeholder)',
			),
			array(
				'quote'  => '"The pre-recorded course fitted perfectly around my shifts."',
				'author' => 'Sample learner · Care Assistant (placeholder)',
			),
		),
		'logos'  => array(),
	) );
	$slides = ! empty( $a['slides'] ) ? $a['slides'] : array();
	$logos  = ! empty( $a['logos'] ) ? $a['logos'] : array();
	ob_start();
	?>
	<section class="ig-section ig-section-secondary">
		<div class="mdv-container ig-testimonial-wrap" data-ig-testimonials>
			<div class="ig-quote-icon"><?php echo mdv_icon( 'quote' ); ?></div>
			<?php foreach ( $slides as $idx => $sl ) : ?>
				<div class="ig-testimonial-slide" <?php echo 0 === $idx ? '' : 'hidden'; ?>>
					<blockquote class="ig-quote-text"><?php echo esc_html( $sl['quote'] ?? '' ); ?></blockquote>
					<?php
					$author_parts = array_map( 'trim', explode( '·', (string) ( $sl['author'] ?? '' ), 2 ) );
					?>
					<p class="ig-quote-author"><?php echo esc_html( $author_parts[0] ); ?><?php if ( ! empty( $author_parts[1] ) ) : ?> <span>· <?php echo esc_html( $author_parts[1] ); ?></span><?php endif; ?></p>
				</div>
			<?php endforeach; ?>
			<?php if ( count( $slides ) > 1 ) : ?>
				<div class="ig-quote-dots" role="tablist" aria-label="<?php esc_attr_e( 'Testimonials', 'mdv-safety' ); ?>">
					<?php foreach ( $slides as $idx => $_ ) : ?>
						<button type="button" class="ig-quote-dot <?php echo 0 === $idx ? 'is-active' : ''; ?>" data-slide="<?php echo intval( $idx ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Testimonial %d', 'mdv-safety' ), $idx + 1 ) ); ?>"></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="ig-logos-row">
				<?php if ( ! empty( $logos ) ) : ?>
					<?php foreach ( $logos as $logo ) : ?>
						<div class="ig-logo-box" style="border-style:solid;padding:0.5rem 1rem;">
							<?php if ( ! empty( $logo['url'] ) ) : ?>
								<img src="<?php echo esc_url( $logo['url'] ); ?>" alt="<?php echo esc_attr( $logo['label'] ?? 'Client logo' ); ?>" style="max-height:2.4rem;width:auto;object-fit:contain;">
							<?php else : ?>
								<?php echo esc_html( $logo['label'] ?? __( 'Client logo', 'mdv-safety' ) ); ?>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				<?php else : ?>
					<?php foreach ( array( 'northbuild' => 'NorthBuild', 'greenleaf' => 'Greenleaf Foods', 'harbourline' => 'Harbourline', 'apexcare' => 'ApexCare', 'meridian' => 'Meridian Logistics' ) as $slug => $name ) : ?>
						<div class="ig-logo-box" style="border-style:solid;padding:0.5rem 1rem;"><img src="<?php echo esc_url( get_template_directory_uri() . '/assets/images/clients/' . $slug . '.svg' ); ?>" alt="<?php echo esc_attr( $name ); ?>" width="160" height="38" loading="lazy" style="max-height:2.4rem;max-width:100%;width:auto;object-fit:contain;"></div>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_testimonials_logos', function() { return mdv_render_testimonials_logos(); } );

function mdv_render_faq_accordion( $args = array() ) {
	$default_faqs = array(
		array( 'q' => 'How do I book a course?', 'a' => "Choose a course, pick a session (or instant access for pre-recorded courses), enter participant details and pay securely online. You'll get a booking reference straight away." ),
		array( 'q' => 'Do I receive a certificate?', 'a' => 'Yes — accredited completion certificates are issued immediately upon passing the assessment or completing your session.' ),
		array( 'q' => 'Can I book training for my whole team?', 'a' => 'Yes. Create a Business Manager account to add employees, assign courses and monitor completion from one dashboard.' ),
		array( 'q' => 'What do I need for live online training?', 'a' => 'A laptop, tablet or desktop with internet connection, webcam and audio. Your live link arrives automatically after booking.' ),
	);
	$a = wp_parse_args( $args, array(
		'kicker'    => 'FAQS',
		'title'     => 'Questions, answered',
		'cta_title' => 'Ready to Take the Next Step?',
		'cta_sub'   => 'Start learning today — or talk to us about training for your whole team.',
		'faqs'      => $default_faqs,
	) );
	ob_start();
	?>
	<section id="faqs" class="ig-section">
		<div class="mdv-container">
			<div class="ig-section-header">
				<p class="ig-eyebrow"><?php echo esc_html( $a['kicker'] ); ?></p>
				<h2 class="ig-section-title"><?php echo esc_html( $a['title'] ); ?></h2>
			</div>
			<div class="ig-faq-group" style="max-width:100%;">
				<?php foreach ( $a['faqs'] as $idx => $f ) : ?>
					<details class="ig-faq-item" <?php echo 0 === $idx ? 'open' : ''; ?>>
						<summary class="ig-faq-summary">
							<span><?php echo esc_html( $f['q'] ?? '' ); ?></span>
							<?php echo mdv_icon( 'chevron-down' ); ?>
						</summary>
						<div class="ig-faq-body"><?php echo esc_html( $f['a'] ?? '' ); ?></div>
					</details>
				<?php endforeach; ?>
			</div>
			<div style="margin-top:1.5rem;">
				<a href="<?php echo esc_url( home_url( '/faqs/' ) ); ?>" style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.875rem;font-weight:600;color:var(--ig-primary);">
					<span><?php esc_html_e( 'See all FAQs', 'mdv-safety' ); ?></span>
					<?php echo mdv_icon( 'arrow-right' ); ?>
				</a>
			</div>
		</div>
	</section>

	<section style="padding:0 0 6rem;">
		<div class="mdv-container">
			<div class="ig-cta-banner">
				<div style="color:var(--ig-gold);display:inline-flex;justify-content:center;">
					<?php echo str_replace( 'width="20" height="20"', 'width="40" height="40"', mdv_icon( 'badge-check' ) ); ?>
				</div>
				<h2><?php echo esc_html( $a['cta_title'] ); ?></h2>
				<p style="color:oklch(97% 0.01 255 / 0.75);font-size:1rem;line-height:1.5rem;max-width:32rem;margin:0.75rem auto 0;"><?php echo esc_html( $a['cta_sub'] ); ?></p>
				<div style="display:flex;justify-content:center;flex-wrap:wrap;gap:0.75rem;margin-top:2rem;">
					<a href="<?php echo esc_url( get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' ) ); ?>" class="mdv-btn mdv-btn-gold"><?php esc_html_e( 'Browse Courses', 'mdv-safety' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="mdv-btn ig-btn-ghost-light"><?php esc_html_e( 'Contact Our Team', 'mdv-safety' ); ?></a>
				</div>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mdv_faq_accordion', function() { return mdv_render_faq_accordion(); } );

/* =========================================================================
   FULL SUBPAGE RENDERERS (About, Contact, How It Works, FAQs, Login, Catalogue)
   ========================================================================= */

function mdv_render_course_catalogue_section( $args = array() ) {
	$a = wp_parse_args( $args, array(
		'hero_kicker' => 'COURSE CATALOGUE',
		'hero_title'  => 'Find your next course',
		'hero_sub'    => 'Professional Health & Safety training in three flexible formats. All courses shown are sample content.',
	) );
	$active_format = isset( $_GET['format'] ) ? sanitize_text_field( wp_unslash( $_GET['format'] ) ) : 'all';
	$active_kw     = isset( $_GET['kw'] ) ? sanitize_text_field( wp_unslash( $_GET['kw'] ) ) : ( isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '' );
	$active_cat    = isset( $_GET['cat'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['cat'] ) ) ) : '';

	$courses = new WP_Query( array(
		'post_type'      => 'hs_course',
		'posts_per_page' => -1,
		'post_status'    => 'publish',
	) );

	$categories = mdv_course_category_choices();

	ob_start();
	?>
	<section class="ig-page-hero">
		<div class="mdv-container">
			<p class="ig-eyebrow"><?php echo esc_html( $a['hero_kicker'] ); ?></p>
			<h1 class="ig-page-hero-title"><?php echo esc_html( $a['hero_title'] ); ?></h1>
			<div class="ig-page-hero-sub"><?php echo esc_html( $a['hero_sub'] ); ?></div>
		</div>
	</section>

	<div class="mdv-container">
		<div class="ig-archive-bar" id="ig-archive-controls">
			<div class="ig-search-input-box" style="flex:1;min-width:220px;">
				<?php echo mdv_icon( 'search' ); ?>
				<input type="search" id="ig-cat-search" value="<?php echo esc_attr( $active_kw ); ?>" placeholder="<?php esc_attr_e( 'Search courses...', 'mdv-safety' ); ?>" aria-label="<?php esc_attr_e( 'Search courses', 'mdv-safety' ); ?>" style="width:100%;height:2.65rem;border:1px solid var(--ig-input);border-radius:var(--ig-radius-lg);padding:0 0.9rem;font-size:0.9rem;">
			</div>

			<div class="mdv-filter-tabs" style="margin-bottom:0;" id="ig-cat-format-pills">
				<button type="button" class="mdv-filter-tab <?php echo 'all' === $active_format ? 'is-active' : ''; ?>" data-format="all"><?php esc_html_e( 'All', 'mdv-safety' ); ?></button>
				<button type="button" class="mdv-filter-tab <?php echo 'face_to_face' === $active_format ? 'is-active' : ''; ?>" data-format="face_to_face"><?php esc_html_e( 'Face-to-Face', 'mdv-safety' ); ?></button>
				<button type="button" class="mdv-filter-tab <?php echo 'live_online' === $active_format ? 'is-active' : ''; ?>" data-format="live_online"><?php esc_html_e( 'Live Online', 'mdv-safety' ); ?></button>
				<button type="button" class="mdv-filter-tab <?php echo 'pre_recorded' === $active_format ? 'is-active' : ''; ?>" data-format="pre_recorded"><?php esc_html_e( 'Pre-Recorded', 'mdv-safety' ); ?></button>
			</div>

			<select id="ig-cat-sort" aria-label="<?php esc_attr_e( 'Sort courses', 'mdv-safety' ); ?>" style="height:2.65rem;border:1px solid var(--ig-input);border-radius:var(--ig-radius-lg);padding:0 0.85rem;font-size:0.875rem;background:var(--ig-bg);">
				<option value="popular"><?php esc_html_e( 'Most popular', 'mdv-safety' ); ?></option>
				<option value="price_asc"><?php esc_html_e( 'Price: low to high', 'mdv-safety' ); ?></option>
				<option value="price_desc"><?php esc_html_e( 'Price: high to low', 'mdv-safety' ); ?></option>
				<option value="az"><?php esc_html_e( 'A–Z', 'mdv-safety' ); ?></option>
			</select>
		</div>

		<div class="ig-archive-layout">
			<aside class="ig-card-surface ig-filter-sidebar" aria-label="<?php esc_attr_e( 'Course Filters', 'mdv-safety' ); ?>">
				<div class="ig-filter-group">
					<h4><?php esc_html_e( 'Training format', 'mdv-safety' ); ?></h4>
					<label class="ig-check-option"><input type="checkbox" class="ig-filter-fmt" value="face_to_face" <?php checked( $active_format, 'face_to_face' ); ?>> <?php esc_html_e( 'Face-to-Face', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="checkbox" class="ig-filter-fmt" value="live_online" <?php checked( $active_format, 'live_online' ); ?>> <?php esc_html_e( 'Live Online', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="checkbox" class="ig-filter-fmt" value="pre_recorded" <?php checked( $active_format, 'pre_recorded' ); ?>> <?php esc_html_e( 'Pre-Recorded', 'mdv-safety' ); ?></label>
				</div>

				<div class="ig-filter-group">
					<h4><?php esc_html_e( 'Category', 'mdv-safety' ); ?></h4>
					<?php foreach ( $categories as $cat_key => $cat_label ) : ?>
						<label class="ig-check-option">
							<input type="checkbox" class="ig-filter-cat" value="<?php echo esc_attr( $cat_key ); ?>" <?php checked( $active_cat, $cat_key ); ?>>
							<?php echo esc_html( $cat_label ); ?>
						</label>
					<?php endforeach; ?>
				</div>

				<div class="ig-filter-group">
					<h4><?php esc_html_e( 'Duration', 'mdv-safety' ); ?></h4>
					<label class="ig-check-option"><input type="radio" name="ig_dur" value="any" checked> <?php esc_html_e( 'Any', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="radio" name="ig_dur" value="up_to_2_hrs"> <?php esc_html_e( 'Up to 2 hrs', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="radio" name="ig_dur" value="2_4_hrs"> <?php esc_html_e( '2–4 hrs', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="radio" name="ig_dur" value="full_day"> <?php esc_html_e( 'Full day', 'mdv-safety' ); ?></label>
				</div>

				<div class="ig-filter-group">
					<h4><?php esc_html_e( 'Max price:', 'mdv-safety' ); ?> <?php echo esc_html( mdv_currency_symbol() ); ?><span id="ig-price-val">200</span></h4>
					<input type="range" id="ig-filter-price" min="20" max="200" step="5" value="200" style="width:100%;accent-color:var(--ig-primary);">
				</div>

				<div class="ig-filter-group">
					<h4><?php esc_html_e( 'Level', 'mdv-safety' ); ?></h4>
					<label class="ig-check-option"><input type="radio" name="ig_lvl" value="any" checked> <?php esc_html_e( 'Any', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="radio" name="ig_lvl" value="Introductory"> <?php esc_html_e( 'Introductory', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="radio" name="ig_lvl" value="Intermediate"> <?php esc_html_e( 'Intermediate', 'mdv-safety' ); ?></label>
					<label class="ig-check-option"><input type="radio" name="ig_lvl" value="Advanced"> <?php esc_html_e( 'Advanced', 'mdv-safety' ); ?></label>
				</div>

				<button type="button" id="ig-reset-filters" class="mdv-btn mdv-btn-outline" style="width:100%;font-size:0.85rem;">
					<?php esc_html_e( 'Reset filters', 'mdv-safety' ); ?>
				</button>
			</aside>

			<div>
				<p id="ig-course-count" style="font-size:0.85rem;color:var(--ig-muted-fg);margin:0 0 1rem;">
					<?php printf( esc_html__( '%d courses found', 'mdv-safety' ), intval( $courses->found_posts ) ); ?>
				</p>

				<?php if ( $courses->have_posts() ) : ?>
					<div class="mdv-course-grid" id="ig-archive-grid">
						<?php
						while ( $courses->have_posts() ) :
							$courses->the_post();
							echo mdv_render_course_card( get_the_ID() );
						endwhile;
						wp_reset_postdata();
						?>
					</div>
					<div id="ig-archive-empty" class="ig-card-surface" style="display:none;padding:2.5rem;text-align:center;">
						<p style="color:var(--ig-muted-fg);margin:0 0 1rem;"><?php esc_html_e( 'No courses match the selected filters.', 'mdv-safety' ); ?></p>
						<button type="button" onclick="document.getElementById('ig-reset-filters').click()" class="mdv-btn mdv-btn-primary"><?php esc_html_e( 'Reset filters', 'mdv-safety' ); ?></button>
					</div>
				<?php else : ?>
					<div class="ig-card-surface" style="padding:2.5rem;text-align:center;">
						<p style="color:var(--ig-muted-fg);margin:0 0 1rem;"><?php esc_html_e( 'No courses found yet.', 'mdv-safety' ); ?></p>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=mdv-theme-setup' ) ); ?>" class="mdv-btn mdv-btn-primary"><?php esc_html_e( 'Run Theme Starter Setup', 'mdv-safety' ); ?></a>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

function mdv_render_about_page( $args = array() ) {
	$courses_url      = get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' );
	$default_founders = array(
		array(
			'initials' => 'IG',
			'photo'    => '',
			'name'     => 'Ismay Gambin, MBA',
			'role'     => 'Founder | I&G Academy – Initiative to Grow',
			'bio'      => "With over 30 years of experience in leadership, management, occupational health and safety, and education, Ismay Gambin is passionate about empowering people through knowledge and lifelong learning.\nHolding an MBA and qualifications in occupational health and safety, workplace psychology and industrial relations, she combines extensive practical experience with a people-focused approach to professional development.\nAs Founder of I&G Academy, Ismay is committed to making learning accessible and meaningful, helping individuals and organisations develop skills, build confidence and reach their full potential.",
			'quote'    => '“Take the Initiative. Embrace Growth.”',
		),
		array(
			'initials' => 'GB',
			'photo'    => '',
			'name'     => 'Greta Bondin',
			'role'     => 'Co-Founder | I&G Academy – Initiative to Grow',
			'bio'      => "With over 30 years of experience in administration, HR, business operations and project coordination, Greta Bondin brings extensive professional knowledge and organisational expertise to I&G Academy.\nShe holds a BA in Management, alongside qualifications in payroll, HR administration, employment law, GDPR, and coaching and mentoring.\nAs Co-Founder, Greta oversees the Academy's administration and daily operations, ensuring a professional and welcoming experience for learners and trainers alike.\nPassionate about continuous development, she believes in creating opportunities for individuals to build confidence, develop their skills and achieve their professional goals.",
			'quote'    => '',
		),
	);
	$default_values = array(
		array( 'icon' => 'shield-check', 'title' => 'Safety first', 'desc' => 'Every course is built to protect people at work.' ),
		array( 'icon' => 'sprout', 'title' => 'Initiative to grow', 'desc' => 'We help learners and teams build lasting capability.' ),
		array( 'icon' => 'lightbulb', 'title' => 'Practical learning', 'desc' => 'Real scenarios, clear guidance, no jargon.' ),
		array( 'icon' => 'heart', 'title' => 'Supportive', 'desc' => 'Friendly trainers and help whenever you need it.' ),
	);

	$a = wp_parse_args( $args, array(
		'hero_kicker'     => 'ABOUT US',
		'hero_title'      => 'Initiative to Grow',
		'hero_sub'        => 'We believe great training changes workplaces. I&G Training Academy brings professional Health & Safety learning together in one modern, simple platform.',
		'story_kicker'    => 'OUR STORY',
		'story_title'     => 'I&G Academy – Initiative to Grow',
		'story_image'     => MDV_THEME_URI . '/assets/images/ig_fire_safety.jpg',
		'story_body'      => "I&G Academy – Initiative to Grow was founded by Ismay Gambin and Greta Bondin, two professionals who share a passion for learning, personal development and empowering others.\nWith over 30 years of professional experience each, Ismay and Greta bring together extensive knowledge and expertise in leadership, management, occupational health and safety, education, human resources and business administration.\nCombining their diverse backgrounds, qualifications and practical experience, they created I&G Academy with a shared vision: to make learning accessible, engaging and meaningful, providing individuals and organisations with opportunities to develop skills, build confidence and reach their full potential.\nAt I&G Academy, we believe that growth begins with initiative and that learning is a lifelong journey. We are committed to creating a welcoming and professional learning environment where knowledge is shared, potential is nurtured and personal and professional development is encouraged.\nOur mission is simple: to inspire people to take the initiative, embrace opportunities and grow with confidence.",
		'story_tagline'   => 'Take the Initiative. Embrace Growth.',
		'story_cta_text'  => 'Explore courses',
		'mission_kicker'  => 'MISSION STATEMENT',
		'mission_title'   => 'Our mission',
		'mission_body'    => "Our mission is to empower adults to take initiative in their personal and professional development by providing accessible, relevant and high-quality training that enhances their knowledge, skills, confidence and career opportunities.\nThrough practical learning, professional guidance and a learner-centred approach, we strive to understand and respond to the needs of individuals, employers and the wider community. We are committed to delivering valuable training solutions that address real workplace and professional challenges, support career progression and contribute to developing a competent, adaptable and safety-conscious workforce.\nWe aim to build lasting relationships based on trust, integrity, effective communication and customer satisfaction, while continuously improving our services and maintaining high professional standards.",
		'founders_kicker' => 'MEET THE FOUNDERS',
		'founders_title'  => 'The people behind I&G',
		'founders'        => $default_founders,
		'values_kicker'   => 'OUR VALUES',
		'values_title'    => 'What we stand for',
		'values'          => $default_values,
	) );

	ob_start();
	?>
	<section class="ig-page-hero">
		<div class="mdv-container">
			<p class="ig-eyebrow"><?php echo esc_html( $a['hero_kicker'] ); ?></p>
			<h1 class="ig-page-hero-title"><?php echo esc_html( $a['hero_title'] ); ?></h1>
			<div class="ig-page-hero-sub"><?php echo esc_html( $a['hero_sub'] ); ?></div>
		</div>
	</section>

	<section class="ig-section-lg">
		<div class="mdv-container ig-about-story">
			<img class="ig-about-story-img" src="<?php echo esc_url( $a['story_image'] ); ?>" alt="<?php echo esc_attr( $a['story_title'] ); ?>">
			<div>
				<p class="ig-eyebrow"><?php echo esc_html( $a['story_kicker'] ); ?></p>
				<h2 class="ig-h2-3xl"><?php echo esc_html( $a['story_title'] ); ?></h2>
				<div class="ig-prose-muted" style="margin-top:1rem;">
					<?php foreach ( array_filter( array_map( 'trim', explode( "\n", (string) $a['story_body'] ) ) ) as $para ) : ?>
						<p><?php echo esc_html( $para ); ?></p>
					<?php endforeach; ?>
				</div>
				<?php if ( ! empty( $a['story_tagline'] ) ) : ?>
					<p class="ig-tagline"><?php echo esc_html( $a['story_tagline'] ); ?></p>
				<?php endif; ?>
				<a href="<?php echo esc_url( $courses_url ); ?>" class="mdv-btn mdv-btn-primary" style="margin-top:2rem;"><?php echo esc_html( $a['story_cta_text'] ); ?></a>
			</div>
		</div>
	</section>

	<section class="ig-section-lg ig-section-secondary">
		<div class="mdv-container">
			<div class="ig-section-head">
				<p class="ig-eyebrow"><?php echo esc_html( $a['mission_kicker'] ); ?></p>
				<h2 class="ig-h2-4xl"><?php echo esc_html( $a['mission_title'] ); ?></h2>
			</div>
			<div class="ig-prose-muted" style="max-width:48rem;margin:0 auto;--ig-prose-gap:1.25rem;">
				<?php foreach ( array_filter( array_map( 'trim', explode( "\n", (string) $a['mission_body'] ) ) ) as $para ) : ?>
					<p><?php echo esc_html( $para ); ?></p>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="ig-section-lg">
		<div class="mdv-container">
			<div class="ig-section-head">
				<p class="ig-eyebrow"><?php echo esc_html( $a['founders_kicker'] ); ?></p>
				<h2 class="ig-h2-4xl"><?php echo esc_html( $a['founders_title'] ); ?></h2>
			</div>
			<div class="ig-founders-grid">
				<?php foreach ( $a['founders'] as $f ) : ?>
					<article class="ig-card-surface ig-founder-card">
						<div style="display:flex;align-items:center;gap:1rem;">
							<?php if ( ! empty( $f['photo'] ) ) : ?>
								<img class="ig-founder-avatar" src="<?php echo esc_url( $f['photo'] ); ?>" alt="<?php echo esc_attr( $f['name'] ?? '' ); ?>" style="object-fit:cover;">
							<?php else : ?>
								<div class="ig-founder-avatar"><?php echo esc_html( $f['initials'] ?? 'IG' ); ?></div>
							<?php endif; ?>
							<div style="min-width:0;">
								<h3 class="ig-founder-name"><?php echo esc_html( $f['name'] ?? '' ); ?></h3>
								<p class="ig-founder-role"><?php echo esc_html( $f['role'] ?? '' ); ?></p>
							</div>
						</div>
						<div class="ig-gold-rule" style="margin:1.25rem 0;"></div>
						<div class="ig-prose-muted">
							<?php foreach ( array_filter( array_map( 'trim', explode( "\n", (string) ( $f['bio'] ?? '' ) ) ) ) as $bp ) : ?>
								<p><?php echo esc_html( $bp ); ?></p>
							<?php endforeach; ?>
						</div>
						<?php if ( ! empty( $f['quote'] ) ) : ?>
							<blockquote class="ig-founder-quote"><?php echo esc_html( $f['quote'] ); ?></blockquote>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="ig-section-lg">
		<div class="mdv-container">
			<div class="ig-section-head">
				<p class="ig-eyebrow"><?php echo esc_html( $a['values_kicker'] ); ?></p>
				<h2 class="ig-h2-4xl"><?php echo esc_html( $a['values_title'] ); ?></h2>
			</div>
			<div class="ig-values-grid">
				<?php foreach ( $a['values'] as $val ) : ?>
					<div class="ig-card-surface" style="padding:1.5rem;">
						<span class="ig-value-icon"><?php echo mdv_icon( $val['icon'] ?? 'shield-check' ); ?></span>
						<h3 class="ig-feature-title"><?php echo esc_html( $val['title'] ?? '' ); ?></h3>
						<p class="ig-feature-desc"><?php echo esc_html( $val['desc'] ?? '' ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

function mdv_render_contact_page( $args = array() ) {
	$a = wp_parse_args( $args, array(
		'hero_kicker'   => 'CONTACT',
		'hero_title'    => "Let's talk training",
		'hero_sub'      => "Questions about a course or training for your team? We'll get back to you within one working day.",
		'phone'         => '+356 9976 4900',
		'email_primary' => 'hello@igacademy.mt',
		'email_admin'   => 'admin@igacademy.mt',
		'address'       => 'Triq il-Bizantini, Qrendi, Malta',
		'btn_text'      => 'Send message',
		'map_kicker'    => 'FIND US',
		'map_title'     => 'Visit us in Qrendi',
		'map_sub'       => 'Triq il-Bizantini, Qrendi, Malta — directions and parking details available on arrival.',
		'map_query'     => 'Triq il-Bizantini, Qrendi, Malta',
	) );
	ob_start();
	?>
	<section class="ig-page-hero">
		<div class="mdv-container">
			<p class="ig-eyebrow"><?php echo esc_html( $a['hero_kicker'] ); ?></p>
			<h1 class="ig-page-hero-title"><?php echo esc_html( $a['hero_title'] ); ?></h1>
			<div class="ig-page-hero-sub"><?php echo esc_html( $a['hero_sub'] ); ?></div>
		</div>
	</section>

	<section class="ig-section-lg">
		<div class="mdv-container ig-contact-grid">
			<form class="ig-card-surface ig-contact-form" onsubmit="return window.mdvSubmitContact(event, this)">
				<label class="ig-field-label"><?php esc_html_e( 'Name', 'mdv-safety' ); ?>
					<input type="text" name="name" required class="ig-input-field">
				</label>
				<label class="ig-field-label"><?php esc_html_e( 'Email', 'mdv-safety' ); ?>
					<input type="email" name="email" required class="ig-input-field">
				</label>
				<label class="ig-field-label"><?php esc_html_e( 'Phone', 'mdv-safety' ); ?>
					<input type="tel" name="phone" class="ig-input-field">
				</label>
				<label class="ig-field-label"><?php esc_html_e( 'Enquiry type', 'mdv-safety' ); ?>
					<select name="enquiry_type" class="ig-input-field">
						<option value="Course question"><?php esc_html_e( 'Course question', 'mdv-safety' ); ?></option>
						<option value="Business / group training"><?php esc_html_e( 'Business / group training', 'mdv-safety' ); ?></option>
						<option value="On-site training"><?php esc_html_e( 'On-site training', 'mdv-safety' ); ?></option>
						<option value="Other"><?php esc_html_e( 'Other', 'mdv-safety' ); ?></option>
					</select>
				</label>
				<label class="ig-field-label ig-col-span-2"><?php esc_html_e( 'Message', 'mdv-safety' ); ?>
					<textarea name="message" rows="5" required class="ig-input-field"></textarea>
				</label>
				<div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;">
					<label><?php esc_html_e( 'Website', 'mdv-safety' ); ?><input type="text" name="website" tabindex="-1" autocomplete="off"></label>
				</div>
				<button type="submit" class="mdv-btn mdv-btn-gold ig-col-span-2" style="justify-self:start;"><?php echo esc_html( $a['btn_text'] ); ?></button>
				<div id="ig-contact-status" class="ig-col-span-2" style="font-size:0.875rem;" aria-live="polite"></div>
			</form>

			<div style="display:flex;flex-direction:column;gap:1rem;">
				<?php
				$info = array(
					array( 'phone', __( 'Phone', 'mdv-safety' ), $a['phone'], 'tel:' . preg_replace( '/[^0-9+]/', '', $a['phone'] ) ),
					array( 'mail', __( 'Email', 'mdv-safety' ), $a['email_primary'], 'mailto:' . $a['email_primary'] ),
					array( 'mail', __( 'Email (admin)', 'mdv-safety' ), $a['email_admin'], 'mailto:' . $a['email_admin'] ),
					array( 'map-pin', __( 'Address', 'mdv-safety' ), $a['address'], 'https://maps.google.com/?q=' . rawurlencode( $a['map_query'] ) ),
				);
				foreach ( $info as $it ) : ?>
					<div class="ig-card-surface ig-contact-card">
						<span class="ig-contact-icon"><?php echo mdv_icon( $it[0] ); ?></span>
						<div style="min-width:0;">
							<p class="ig-contact-label"><?php echo esc_html( $it[1] ); ?></p>
							<a class="ig-contact-value" href="<?php echo esc_url( $it[3] ); ?>"<?php echo 'map-pin' === $it[0] ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $it[2] ); ?></a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="ig-section-lg">
		<div class="mdv-container">
			<div class="ig-section-head">
				<p class="ig-eyebrow"><?php echo esc_html( $a['map_kicker'] ); ?></p>
				<h2 class="ig-h2-4xl"><?php echo esc_html( $a['map_title'] ); ?></h2>
				<p style="margin:0.75rem 0 0;color:var(--ig-muted-fg);line-height:1.5rem;"><?php echo esc_html( $a['map_sub'] ); ?></p>
			</div>
			<div class="ig-card-surface" style="overflow:hidden;padding:0;">
				<iframe title="<?php echo esc_attr( $a['map_title'] ); ?>" src="https://maps.google.com/maps?q=<?php echo rawurlencode( $a['map_query'] ); ?>&t=&z=15&ie=UTF8&iwloc=&output=embed" style="display:block;width:100%;height:26rem;border:0;" loading="lazy"></iframe>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

function mdv_render_how_it_works_page( $args = array() ) {
	$default_steps = array(
		array( 'icon' => 'search', 'kicker' => 'STEP 1', 'title' => 'Find Your Course', 'desc' => 'Search by topic, format or category.' ),
		array( 'icon' => 'credit-card', 'kicker' => 'STEP 2', 'title' => 'Book & Register', 'desc' => 'Choose a date and pay securely online.' ),
		array( 'icon' => 'graduation-cap', 'kicker' => 'STEP 3', 'title' => 'Complete Your Training', 'desc' => 'Attend in person, live online or on demand.' ),
		array( 'icon' => 'chart-line', 'kicker' => 'STEP 4', 'title' => 'Track Your Progress', 'desc' => 'See progress and certificates in your dashboard.' ),
	);
	$a = wp_parse_args( $args, array(
		'hero_kicker' => 'HOW IT WORKS',
		'hero_title'  => 'Simple from start to certificate',
		'hero_sub'    => 'Four easy steps, whichever way you choose to learn.',
		'steps'       => $default_steps,
		'cta_text'    => 'Find your course',
	) );
	ob_start();
	?>
	<section class="ig-page-hero">
		<div class="mdv-container">
			<p class="ig-eyebrow"><?php echo esc_html( $a['hero_kicker'] ); ?></p>
			<h1 class="ig-page-hero-title"><?php echo esc_html( $a['hero_title'] ); ?></h1>
			<div class="ig-page-hero-sub"><?php echo esc_html( $a['hero_sub'] ); ?></div>
		</div>
	</section>
	<section class="ig-section">
		<div class="mdv-container" style="max-width:52rem;">
			<div style="display:grid;gap:1.15rem;">
				<?php foreach ( $a['steps'] as $st ) : ?>
					<div class="ig-card-surface" style="padding:1.5rem;display:flex;align-items:flex-start;gap:1.15rem;">
						<div style="width:3rem;height:3rem;border-radius:9999px;background:var(--ig-navy);color:var(--ig-gold);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;">
							<?php echo mdv_icon( $st['icon'] ?? 'search' ); ?>
						</div>
						<div>
							<div class="ig-eyebrow"><?php echo esc_html( $st['kicker'] ?? '' ); ?></div>
							<h2 style="font-size:1.2rem;margin:0.25rem 0 0.35rem;"><?php echo esc_html( $st['title'] ?? '' ); ?></h2>
							<p style="color:var(--ig-muted-fg);margin:0;"><?php echo esc_html( $st['desc'] ?? '' ); ?></p>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<div style="text-align:center;margin-top:2rem;">
				<a href="<?php echo esc_url( get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' ) ); ?>" class="mdv-btn mdv-btn-gold"><?php echo esc_html( $a['cta_text'] ); ?></a>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

function mdv_render_faqs_page( $args = array() ) {
	$default_faqs = array(
		array( 'q' => 'How do I book a course?', 'a' => "Choose a course, pick a session (or instant access for pre-recorded courses), enter participant details and pay securely online. You'll get a booking reference straight away." ),
		array( 'q' => 'Do I receive a certificate?', 'a' => 'Yes — accredited completion certificates are issued immediately upon passing the assessment or completing your session.' ),
		array( 'q' => 'Can I book training for my whole team?', 'a' => 'Yes. Create a Business Manager account to add employees, assign courses and monitor completion from one dashboard.' ),
		array( 'q' => 'What do I need for live online training?', 'a' => 'A laptop, tablet or desktop with internet connection, webcam and audio. Your live link arrives automatically after booking.' ),
		array( 'q' => 'Can you deliver training at our premises?', 'a' => 'Yes — we offer on-site group delivery across Malta and Gozo tailored to your workplace schedule.' ),
		array( 'q' => 'What is your cancellation policy?', 'a' => 'You can reschedule face-to-face or live online sessions up to 48 hours before the start date at no extra charge.' ),
	);
	$a = wp_parse_args( $args, array(
		'hero_kicker'      => 'FAQS',
		'hero_title'       => 'Frequently asked questions',
		'hero_sub'         => '',
		'faqs'             => $default_faqs,
		'bottom_prompt'    => 'Still have a question?',
		'bottom_link_text' => 'Contact our team.',
	) );
	ob_start();
	?>
	<section class="ig-page-hero">
		<div class="mdv-container">
			<p class="ig-eyebrow"><?php echo esc_html( $a['hero_kicker'] ); ?></p>
			<h1 class="ig-page-hero-title"><?php echo esc_html( $a['hero_title'] ); ?></h1>
			<?php if ( ! empty( $a['hero_sub'] ) ) : ?>
				<div class="ig-page-hero-sub"><?php echo esc_html( $a['hero_sub'] ); ?></div>
			<?php endif; ?>
		</div>
	</section>
	<section class="ig-section">
		<div class="mdv-container">
			<div class="ig-faq-group" style="max-width:100%;">
				<?php foreach ( $a['faqs'] as $idx => $f ) : ?>
					<details class="ig-faq-item" <?php echo 0 === $idx ? 'open' : ''; ?>>
						<summary class="ig-faq-summary"><span><?php echo esc_html( $f['q'] ?? '' ); ?></span><?php echo mdv_icon( 'chevron-down' ); ?></summary>
						<div class="ig-faq-body"><?php echo esc_html( $f['a'] ?? '' ); ?></div>
					</details>
				<?php endforeach; ?>
			</div>
			<p style="margin-top:1.5rem;font-size:0.9rem;color:var(--ig-muted-fg);">
				<?php echo esc_html( $a['bottom_prompt'] ); ?>
				<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" style="color:var(--ig-primary);font-weight:600;"><?php echo esc_html( $a['bottom_link_text'] ); ?></a>
			</p>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

function mdv_render_login_page( $args = array() ) {
	if ( is_user_logged_in() ) {
		$u = wp_get_current_user();
		return '<section class="ig-hero-wrap" style="padding:4rem 0 6rem;"><div class="mdv-container" style="max-width:28rem;"><div class="ig-card-surface" style="padding:2rem;text-align:center;"><p style="margin:0 0 1rem;">' . esc_html( sprintf( __( 'Signed in as %s', 'mdv-safety' ), $u->display_name ) ) . '</p><a class="mdv-btn mdv-btn-primary" href="' . esc_url( mdv_account_url_for_user( $u ) ) . '">' . esc_html__( 'Go to my dashboard', 'mdv-safety' ) . '</a></div></div></section>';
	}
	$view = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : '';
	if ( in_array( $view, array( 'forgot', 'reset' ), true ) && function_exists( 'mdv_auth_forgot_reset_html' ) ) {
		return mdv_auth_forgot_reset_html( $view );
	}
	$a = wp_parse_args( $args, array(
		'login_label'    => 'Login',
		'register_label' => 'Register',
		'business_label' => 'Business',
		'helper_note'    => 'Sign in as a student, employee, or business manager.',
	) );
	ob_start();
	?>
	<section class="ig-hero-wrap" style="padding:4rem 0 6rem;">
		<div class="mdv-container" style="max-width:28rem;">
			<div class="ig-card-surface" style="padding:2rem;">
				<div style="text-align:center;margin-bottom:1.25rem;">
					<?php echo mdv_brand_logo_svg( 50 ); ?>
				</div>
				<div class="mdv-filter-tabs" style="justify-content:center;background:var(--ig-muted);padding:0.25rem;border-radius:9999px;margin-bottom:1.25rem;" id="ig-auth-tabs">
					<button type="button" class="mdv-filter-tab is-active" data-tab="login" style="flex:1;border:none;"><?php echo esc_html( $a['login_label'] ); ?></button>
					<button type="button" class="mdv-filter-tab" data-tab="register" style="flex:1;border:none;background:transparent;"><?php echo esc_html( $a['register_label'] ); ?></button>
					<button type="button" class="mdv-filter-tab" data-tab="business" style="flex:1;border:none;background:transparent;"><?php echo esc_html( $a['business_label'] ); ?></button>
				</div>

				<?php echo function_exists( 'mdv_auth_notice_html' ) ? mdv_auth_notice_html() : ''; ?>
				<div id="ig-auth-login">
					<?php echo mdv_auth_login_form_html(); ?>
				</div>

				<div id="ig-auth-register" hidden>
					<form onsubmit="return window.mdvRegisterStudent(event, this)">
						<label class="mdv-label"><?php esc_html_e( 'Full Name', 'mdv-safety' ); ?>
							<input type="text" name="name" required class="mdv-input" placeholder="Alex Camilleri">
						</label>
						<label class="mdv-label"><?php esc_html_e( 'Email', 'mdv-safety' ); ?>
							<input type="email" name="email" required class="mdv-input" placeholder="alex@example.com">
						</label>
						<label class="mdv-label"><?php esc_html_e( 'Password', 'mdv-safety' ); ?>
							<input type="password" name="password" required class="mdv-input" minlength="8">
						</label>
						<?php echo function_exists( 'mdv_render_captcha_field' ) ? mdv_render_captcha_field( 'register_student' ) : ''; ?>
						<button type="submit" class="mdv-btn mdv-btn-primary" style="width:100%;"><?php esc_html_e( 'Create Learner Account', 'mdv-safety' ); ?></button>
					</form>
				</div>

				<div id="ig-auth-business" hidden>
					<form onsubmit="return window.mdvRegisterCompany(event, this)">
						<label class="mdv-label"><?php esc_html_e( 'Company Name', 'mdv-safety' ); ?>
							<input type="text" name="company_name" required class="mdv-input" placeholder="Valletta Logistics Ltd">
						</label>
						<label class="mdv-label"><?php esc_html_e( 'Manager Full Name', 'mdv-safety' ); ?>
							<input type="text" name="manager_name" required class="mdv-input" placeholder="Matteo Borg">
						</label>
						<label class="mdv-label"><?php esc_html_e( 'Work Email', 'mdv-safety' ); ?>
							<input type="email" name="email" required class="mdv-input" placeholder="matteo@company.com">
						</label>
						<label class="mdv-label"><?php esc_html_e( 'Password', 'mdv-safety' ); ?>
							<input type="password" name="password" required class="mdv-input" minlength="8">
						</label>
						<?php echo function_exists( 'mdv_render_captcha_field' ) ? mdv_render_captcha_field( 'register_business' ) : ''; ?>
						<button type="submit" class="mdv-btn mdv-btn-primary" style="width:100%;"><?php esc_html_e( 'Create Business Account', 'mdv-safety' ); ?></button>
					</form>
				</div>

				<?php if ( ! empty( $a['helper_note'] ) ) : ?>
					<p style="font-size:0.75rem;color:var(--ig-muted-fg);text-align:center;margin:1rem 0 0;"><?php echo esc_html( $a['helper_note'] ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

add_shortcode( 'mdv_course_player', function( $atts ) {
	$a = shortcode_atts( array( 'course_id' => 0 ), $atts );
	$course_id = isset( $_GET['course'] ) ? intval( $_GET['course'] ) : intval( $a['course_id'] );
	if ( $course_id && 'hs_course' !== get_post_type( $course_id ) ) {
		$course_id = 0;
	}
	if ( ! $course_id ) {
		$found = get_posts( array(
			'post_type'      => 'hs_course',
			'posts_per_page' => 1,
			'meta_key'       => '_mdv_format',
			'meta_value'     => 'pre_recorded',
		) );
		$course_id = ! empty( $found ) ? $found[0]->ID : 0;
	}
	if ( ! $course_id ) {
		return '<div class="mdv-container" style="padding:3rem 0;"><p>' . esc_html__( 'No pre-recorded course available yet.', 'mdv-safety' ) . '</p></div>';
	}
	return '<div class="mdv-container" style="padding-top:2.5rem;padding-bottom:4rem;">' . mdv_render_course_player_ui( $course_id ) . '</div>';
} );

add_shortcode( 'mdv_course_catalogue', function() { return mdv_render_course_catalogue_section(); } );
add_shortcode( 'mdv_about_page', function() { return mdv_render_about_page(); } );
add_shortcode( 'mdv_contact_page', function() { return mdv_render_contact_page(); } );
add_shortcode( 'mdv_how_it_works_page', function() { return mdv_render_how_it_works_page(); } );
add_shortcode( 'mdv_faqs_page', function() { return mdv_render_faqs_page(); } );
add_shortcode( 'mdv_login_page', function() { return mdv_render_login_page(); } );
