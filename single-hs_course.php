<?php
/**
 * Single Course Page Template - Exact I&G Course Detail, Session Picker, Quantity & Player
 *
 * @package MDV_Safety_Training
 */
get_header();

while ( have_posts() ) :
	the_post();
	$course_id     = get_the_ID();
	$is_elementor  = get_post_meta( $course_id, '_elementor_edit_mode', true ) === 'builder';

	if ( $is_elementor ) {
		echo '<main id="primary">';
		the_content();
		echo '</main>';
		continue;
	}

	$format        = get_post_meta( $course_id, '_mdv_format', true ) ?: 'face_to_face';
	$category      = mdv_course_category_label( $course_id );
	$level         = get_post_meta( $course_id, '_mdv_level', true ) ?: 'Introductory';
	$price         = floatval( get_post_meta( $course_id, '_mdv_price', true ) );
	$has_price     = $price > 0;
	$sample_note   = '1' === (string) get_option( 'mdv_show_sample_prices', '1' );
	$duration      = get_post_meta( $course_id, '_mdv_duration', true ) ?: 'Half day (4 hrs)';
	$accreditation = get_post_meta( $course_id, '_mdv_accreditation', true ) ?: 'OHSA Malta & EU Directive';
	$audience      = get_post_meta( $course_id, '_mdv_audience', true ) ?: 'All employees, new starters and supervisors.';
	$outcomes_raw  = get_post_meta( $course_id, '_mdv_outcomes', true );
	$outcomes      = $outcomes_raw ? array_filter( array_map( 'trim', explode( "\n", $outcomes_raw ) ) ) : array(
		__( 'Understand key workplace hazards and legal duties', 'mdv-safety' ),
		__( 'Follow emergency and evacuation procedures', 'mdv-safety' ),
		__( 'Use safety equipment safely and responsibly', 'mdv-safety' ),
		__( 'Carry out basic workplace risk checks', 'mdv-safety' ),
	);
	$sessions_raw  = get_post_meta( $course_id, '_mdv_sessions', true );
	$sessions      = is_array( $sessions_raw ) ? $sessions_raw : ( json_decode( (string) $sessions_raw, true ) ?: array() );
	$lessons_raw   = get_post_meta( $course_id, '_mdv_lessons', true );
	$lessons       = is_array( $lessons_raw ) ? $lessons_raw : ( json_decode( (string) $lessons_raw, true ) ?: array() );
	$quiz_raw      = get_post_meta( $course_id, '_mdv_quiz', true );
	$quiz          = is_array( $quiz_raw ) ? $quiz_raw : ( json_decode( (string) $quiz_raw, true ) ?: array() );

	$format_labels = array(
		'face_to_face' => __( 'Face-to-Face', 'mdv-safety' ),
		'live_online'  => __( 'Live Online', 'mdv-safety' ),
		'pre_recorded' => __( 'Pre-Recorded', 'mdv-safety' ),
	);
	$thumb_url = get_the_post_thumbnail_url( $course_id, 'large' ) ?: ( MDV_THEME_URI . '/assets/images/course_fire_marshal.jpg' );
	?>
	<main id="primary">
		<section class="ig-page-hero ig-course-hero">
			<div class="mdv-container">
				<div class="ig-breadcrumb">
					<a href="<?php echo esc_url( get_post_type_archive_link( 'hs_course' ) ); ?>"><?php esc_html_e( 'Courses', 'mdv-safety' ); ?></a>
					<span> / </span>
					<span><?php echo esc_html( ucwords( strtolower( $category ) ) ); ?></span>
				</div>
				<div class="ig-pill-row">
					<span class="ig-pill ig-pill-warm"><?php echo esc_html( $format_labels[ $format ] ?? $format ); ?></span>
					<span class="ig-pill ig-pill-plain"><?php echo esc_html( $level ); ?></span>
					<span class="ig-pill ig-pill-plain ig-pill-gold"><?php echo mdv_icon( 'award' ); ?> <?php esc_html_e( 'Certificate', 'mdv-safety' ); ?></span>
				</div>
				<h1 class="ig-course-title"><?php the_title(); ?></h1>
				<p class="ig-course-lead"><?php echo esc_html( get_the_excerpt() ); ?></p>
				<div class="ig-course-meta">
					<span class="ig-meta-item"><?php echo mdv_icon( 'clock' ); ?> <?php echo esc_html( $duration ); ?></span>
					<span class="ig-meta-item"><?php echo mdv_icon( 'globe' ); ?> <?php echo esc_html( $format_labels[ $format ] ?? $format ); ?></span>
				</div>
			</div>
		</section>

		<div class="mdv-container" style="padding-top:3rem;padding-bottom:3rem;">
			<div class="mdv-single-layout">
				<div class="ig-course-main">
					<img class="ig-course-image" src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( get_the_title() ); ?>">

					<section>
						<h2 class="ig-course-h2"><?php esc_html_e( 'What you will learn', 'mdv-safety' ); ?></h2>
						<div class="ig-outcomes-grid">
							<?php foreach ( $outcomes as $item ) : ?>
								<div class="ig-outcome-item">
									<?php echo mdv_icon( 'circle-check' ); ?>
									<span><?php echo esc_html( $item ); ?></span>
								</div>
							<?php endforeach; ?>
						</div>
					</section>

					<section>
						<h2 class="ig-course-h2"><?php esc_html_e( 'Who should attend', 'mdv-safety' ); ?></h2>
						<p style="color:var(--ig-muted-fg);margin:0;"><?php echo esc_html( $audience ); ?></p>
						<p style="font-size:0.875rem;line-height:1.25rem;color:var(--ig-muted-fg);margin:0.5rem 0 0;"><strong style="color:var(--ig-fg);"><?php esc_html_e( 'Entry requirements:', 'mdv-safety' ); ?></strong> <?php esc_html_e( 'None.', 'mdv-safety' ); ?></p>
					</section>

					<?php if ( '' !== trim( get_the_content() ) ) : ?>
						<div class="mdv-prose" style="color:var(--ig-muted-fg);">
							<?php the_content(); ?>
						</div>
					<?php endif; ?>

					<section class="ig-course-modules">
						<h2 class="ig-course-h2"><?php esc_html_e( 'Course content', 'mdv-safety' ); ?></h2>
						<?php if ( ! empty( $lessons ) ) : ?>
							<?php foreach ( $lessons as $idx => $lesson ) : ?>
								<div class="ig-card-surface ig-module-card">
									<h4><?php echo esc_html( $lesson['title'] ?? ( 'Module ' . ( $idx + 1 ) ) ); ?></h4>
									<ul>
										<?php if ( ! empty( $lesson['topics'] ) && is_array( $lesson['topics'] ) ) : ?>
											<?php foreach ( $lesson['topics'] as $topic ) : ?>
												<li><?php echo mdv_icon( 'circle-check' ); ?> <?php echo esc_html( $topic ); ?></li>
											<?php endforeach; ?>
										<?php else : ?>
											<li><?php echo mdv_icon( 'play-circle' ); ?> <?php echo esc_html( ( $lesson['duration'] ?? '' ) ? $lesson['duration'] . ' — ' . __( 'Interactive module & knowledge check', 'mdv-safety' ) : __( 'Interactive module & knowledge check', 'mdv-safety' ) ); ?></li>
										<?php endif; ?>
									</ul>
								</div>
							<?php endforeach; ?>
						<?php else : ?>
							<div class="ig-card-surface ig-module-card">
								<h4><?php esc_html_e( 'Module 1 · Foundations', 'mdv-safety' ); ?></h4>
								<ul>
									<li><?php echo mdv_icon( 'play-circle' ); ?> <?php esc_html_e( 'Core safety principles & regulatory duties', 'mdv-safety' ); ?></li>
									<li><?php echo mdv_icon( 'play-circle' ); ?> <?php esc_html_e( 'Key terminology & workplace responsibilities', 'mdv-safety' ); ?></li>
								</ul>
							</div>
							<div class="ig-card-surface ig-module-card">
								<h4><?php esc_html_e( 'Module 2 · In Practice', 'mdv-safety' ); ?></h4>
								<ul>
									<li><?php echo mdv_icon( 'play-circle' ); ?> <?php esc_html_e( 'Identifying hazards & practical controls', 'mdv-safety' ); ?></li>
									<li><?php echo mdv_icon( 'play-circle' ); ?> <?php esc_html_e( 'Case studies & emergency response', 'mdv-safety' ); ?></li>
								</ul>
							</div>
						<?php endif; ?>
					</section>

					<?php if ( 'pre_recorded' === $format && ! empty( $lessons ) ) : ?>
						<section class="ig-card-surface" style="padding:1.5rem;">
							<h2 style="font-size:1.25rem;margin-bottom:0.5rem;"><?php esc_html_e( 'Interactive Video Modules & Automatic Quiz', 'mdv-safety' ); ?></h2>
							<p style="font-size:0.875rem;color:var(--ig-muted-fg);margin:0 0 1.25rem;">
								<?php esc_html_e( 'Progress is recorded automatically as each module completes. Once all modules reach 100%, your certification quiz unlocks automatically.', 'mdv-safety' ); ?>
							</p>
							<?php echo mdv_render_course_player_ui( $course_id, $lessons, $quiz ); ?>
						</section>
					<?php endif; ?>

					<section>
						<h2 class="ig-course-h2"><?php esc_html_e( 'Assessment & certification', 'mdv-safety' ); ?></h2>
						<p style="color:var(--ig-muted-fg);margin:0;">
							<?php echo esc_html( $accreditation ); ?> &mdash; <?php esc_html_e( 'Short end-of-course knowledge check (pass mark 70%). A digital certificate is issued on successful completion.', 'mdv-safety' ); ?>
						</p>
					</section>

					<section>
						<h2 class="ig-course-h2"><?php esc_html_e( 'Frequently asked questions', 'mdv-safety' ); ?></h2>
						<div class="ig-faq-group" style="max-width:100%;">
							<details class="ig-faq-item" open>
								<summary class="ig-faq-summary"><span><?php esc_html_e( 'How do I book a course?', 'mdv-safety' ); ?></span><?php echo mdv_icon( 'chevron-down' ); ?></summary>
								<div class="ig-faq-body"><?php esc_html_e( 'Choose a session (or instant access for pre-recorded courses), enter participant details and pay securely online. You receive a fiscal receipt and access link right away.', 'mdv-safety' ); ?></div>
							</details>
							<details class="ig-faq-item">
								<summary class="ig-faq-summary"><span><?php esc_html_e( 'Do I receive a certificate?', 'mdv-safety' ); ?></span><?php echo mdv_icon( 'chevron-down' ); ?></summary>
								<div class="ig-faq-body"><?php esc_html_e( 'Yes — accredited completion certificates are issued immediately upon passing the assessment or completing your session.', 'mdv-safety' ); ?></div>
							</details>
							<details class="ig-faq-item">
								<summary class="ig-faq-summary"><span><?php esc_html_e( 'Can I book training for my whole team?', 'mdv-safety' ); ?></span><?php echo mdv_icon( 'chevron-down' ); ?></summary>
								<div class="ig-faq-body"><?php esc_html_e( 'Yes. Create a Business Manager account to add employees, assign courses and monitor completion from one dashboard.', 'mdv-safety' ); ?></div>
							</details>
						</div>
					</section>
				</div>

				<div class="ig-mobile-book" id="ig-mobile-book">
					<div><strong><?php echo $price > 0 ? esc_html( mdv_currency_symbol() . intval( $price ) ) : esc_html__( 'Price on request', 'mdv-safety' ); ?></strong><small><?php esc_html_e( 'per person', 'mdv-safety' ); ?></small></div>
					<a href="#ig-single-booking-widget" class="mdv-btn mdv-btn-gold"><?php esc_html_e( 'Book now', 'mdv-safety' ); ?></a>
				</div>
				<aside class="ig-course-aside">
					<div class="ig-card-surface" style="padding:1.5rem;" id="ig-single-booking-widget" data-unit-price="<?php echo esc_attr( $price ); ?>">
						<div style="display:flex;align-items:baseline;gap:0.4rem;margin-bottom:0.85rem;">
							<strong style="font-size:2rem;font-family:var(--ig-font-display);color:var(--ig-navy);font-variant-numeric:tabular-nums;"><?php echo esc_html( mdv_currency_symbol() . intval( $price ) ); ?></strong>
							<span style="font-size:0.82rem;color:var(--ig-muted-fg);"><?php esc_html_e( 'per person · sample', 'mdv-safety' ); ?></span>
						</div>

						<div style="display:grid;gap:0.35rem;font-size:0.85rem;color:var(--ig-muted-fg);padding-bottom:1rem;margin-bottom:1rem;border-bottom:1px solid var(--ig-border);">
							<span class="ig-meta-item"><?php echo mdv_icon( 'globe' ); ?> <?php echo esc_html( $format_labels[ $format ] ?? $format ); ?></span>
							<span class="ig-meta-item"><?php echo mdv_icon( 'clock' ); ?> <?php echo esc_html( $duration ); ?></span>
						</div>

						<?php if ( ! empty( $sessions ) && 'pre_recorded' !== $format ) : ?>
							<div style="margin-bottom:1rem;">
								<p style="font-size:0.85rem;font-weight:700;color:var(--ig-navy);margin:0 0 0.6rem;"><?php esc_html_e( 'Available dates', 'mdv-safety' ); ?></p>
								<?php foreach ( $sessions as $idx => $session ) :
									$seats      = intval( $session['seats'] ?? 10 );
									$time_label = $session['time'] ?? '';
									$label_val  = mdv_session_label( $session );
									?>
									<label class="ig-session-option <?php echo 0 === $idx ? 'is-selected' : ''; ?>">
										<input type="radio" name="ig_session_radio" value="<?php echo esc_attr( $label_val ); ?>" <?php checked( $idx, 0 ); ?> <?php disabled( $seats <= 0 ); ?>>
										<div style="font-size:0.82rem;">
											<div style="font-weight:700;color:var(--ig-navy);display:flex;align-items:center;gap:0.35rem;">
												<?php echo mdv_icon( 'calendar' ); ?>
												<span><?php echo esc_html( $session['date'] ?? '' ); ?></span>
											</div>
											<?php if ( $time_label ) : ?>
												<div style="color:var(--ig-muted-fg);margin-top:2px;"><?php echo esc_html( $time_label ); ?></div>
											<?php endif; ?>
											<div style="color:var(--ig-muted-fg);display:flex;align-items:center;gap:0.25rem;margin-top:2px;">
												<?php echo mdv_icon( 'map-pin' ); ?>
												<span><?php echo esc_html( $session['location'] ?? '' ); ?></span>
											</div>
										</div>
										<span class="ig-seats-badge <?php echo $seats <= 3 ? 'is-low' : ''; ?>">
											<?php
											/* translators: %d: seats remaining */
											if ( $seats <= 0 ) {
												esc_html_e( 'Sold out', 'mdv-safety' );
											} else {
												printf( esc_html__( '%d left', 'mdv-safety' ), $seats );
											}
											?>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>

						<div style="display:flex;justify-content:space-between;align-items:center;gap:0.75rem;margin-bottom:1rem;">
							<label for="ig-participants-qty" style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.85rem;font-weight:600;color:var(--ig-navy);">
								<?php echo mdv_icon( 'users' ); ?>
								<span><?php esc_html_e( 'Participants', 'mdv-safety' ); ?></span>
							</label>
							<div class="ig-stepper">
								<button type="button" class="ig-stepper-btn" data-step="-1" aria-label="<?php esc_attr_e( 'One fewer participant', 'mdv-safety' ); ?>" aria-controls="ig-participants-qty"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg></button>
								<input type="number" id="ig-participants-qty" value="1" min="1" max="50" inputmode="numeric" aria-live="polite">
								<button type="button" class="ig-stepper-btn" data-step="1" aria-label="<?php esc_attr_e( 'One more participant', 'mdv-safety' ); ?>" aria-controls="ig-participants-qty"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>
							</div>
						</div>

						<?php if ( 'pre_recorded' === $format ) : ?>
						<button type="button" class="mdv-btn mdv-btn-outline" style="width:100%;opacity:0.75;cursor:not-allowed;" disabled>
							<?php esc_html_e( 'Coming Soon', 'mdv-safety' ); ?>
						</button>
						<p style="font-size:0.78rem;color:var(--ig-muted-fg);text-align:center;margin:0.65rem 0 0;">
							<?php esc_html_e( 'Pre-recorded self-paced courses are coming soon.', 'mdv-safety' ); ?>
						</p>
						<?php elseif ( $has_price ) : ?>
						<button
							type="button"
							id="ig-book-now-btn"
							class="mdv-btn mdv-btn-gold"
							style="width:100%;"
							data-course-id="<?php echo intval( $course_id ); ?>"
							data-course-title="<?php echo esc_attr( get_the_title() ); ?>"
							data-course-price="<?php echo esc_attr( $price ); ?>"
							data-course-format="<?php echo esc_attr( $format ); ?>"
						>
							<?php echo esc_html( sprintf( __( 'Book now · %1$s%2$d', 'mdv-safety' ), mdv_currency_symbol(), intval( $price ) ) ); ?>
						</button>

						<?php else : ?>
						<a class="mdv-btn mdv-btn-gold" style="width:100%;" href="<?php echo esc_url( home_url( '/contact/' ) ); ?>"><?php esc_html_e( 'Contact us to book', 'mdv-safety' ); ?></a>
						<?php endif; ?>

						<p style="font-size:0.75rem;color:var(--ig-muted-fg);text-align:center;margin:0.75rem 0 0;">
							<?php esc_html_e( 'Secure checkout · Card & Google Pay', 'mdv-safety' ); ?>
						</p>
					</div>
				</aside>
			</div>
		</div>

		<?php
		$related = new WP_Query( array(
			'post_type'      => 'hs_course',
			'posts_per_page' => 2,
			'post__not_in'   => array( $course_id ),
			'post_status'    => 'publish',
		) );
		if ( $related->have_posts() ) :
			?>
			<section class="ig-section-secondary" style="padding:4rem 0;">
				<div class="mdv-container">
					<h2 class="ig-course-h2" style="margin-bottom:2rem;"><?php esc_html_e( 'Related courses', 'mdv-safety' ); ?></h2>
					<div class="mdv-course-grid ig-related-grid">
						<?php
						while ( $related->have_posts() ) :
							$related->the_post();
							echo mdv_render_course_card( get_the_ID() );
						endwhile;
						wp_reset_postdata();
						?>
					</div>
				</div>
			</section>
			<?php
		endif;
		?>
	</main>
	<?php
endwhile;

get_footer();
