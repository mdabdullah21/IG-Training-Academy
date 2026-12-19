<?php
/**
 * AI Training Assistant: knowledge base built from the whole website,
 * editable Q&A + notes, human hand-off, question log, admin page.
 *
 * @package MDV_Safety_Training
 */

defined( 'ABSPATH' ) || exit;

/* ------------------------------------------------------------------ *
 * Settings
 * ------------------------------------------------------------------ */
function mdv_ai_settings() {
	$s = get_option( 'mdv_ai_settings', array() );
	return wp_parse_args( is_array( $s ) ? $s : array(), array(
		'greeting'      => "Hi! I'm the I&G training assistant. Ask me about courses, dates, prices, certificates or training for your team.",
		'notes'         => '',
		'qa'            => array(),
		'include_pages' => 1,
		'exclude'       => 'login, dashboard, business, admin-dashboard, trainer, cart, checkout, my-account',
		'handoff_text'  => "Of course — you can talk to a member of our team directly. Choose how you'd like to reach us:",
		'phone'         => '+356 9976 4900',
		'email'         => 'hello@igacademy.mt',
		'hours'         => 'Mon–Fri, 9:00–17:00',
		'fallback'      => "I'm not sure about that one. A member of our team can help you directly:",
	) );
}

/* ------------------------------------------------------------------ *
 * Knowledge base (cached; rebuilt automatically when content changes)
 * ------------------------------------------------------------------ */
function mdv_ai_clean( $html ) {
	$html = preg_replace( '#<(script|style|form|noscript|svg|dialog)[^>]*>.*?</\1>#si', ' ', (string) $html );
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

function mdv_ai_build_kb() {
	$s      = mdv_ai_settings();
	$chunks = array();

	// Courses — the most important source.
	$courses = get_posts( array( 'post_type' => 'hs_course', 'posts_per_page' => -1, 'post_status' => 'publish' ) );
	foreach ( $courses as $c ) {
		$meta  = get_post_meta( $c->ID );
		$m     = function ( $k ) use ( $meta ) { return isset( $meta[ $k ][0] ) ? maybe_unserialize( $meta[ $k ][0] ) : ''; };
		$cats  = wp_get_post_terms( $c->ID, 'hs_course_category', array( 'fields' => 'names' ) );
		$facts = array();
		$fmt   = array( 'face_to_face' => 'Face-to-face', 'live_online' => 'Live online', 'pre_recorded' => 'Pre-recorded (self-paced online)' );
		if ( $m( '_mdv_format' ) ) { $facts[] = 'Format: ' . ( $fmt[ $m( '_mdv_format' ) ] ?? $m( '_mdv_format' ) ); }
		if ( '' !== $m( '_mdv_price' ) ) { $facts[] = 'Price: €' . $m( '_mdv_price' ) . ' per person'; }
		foreach ( array( '_mdv_duration' => 'Duration', '_mdv_location' => 'Location', '_mdv_level' => 'Level', '_mdv_accreditation' => 'Accreditation', '_mdv_certificate' => 'Certificate', '_mdv_audience' => 'Who it is for', '_mdv_availability' => 'Availability' ) as $k => $label ) {
			if ( is_string( $m( $k ) ) && '' !== $m( $k ) ) { $facts[] = $label . ': ' . $m( $k ); }
		}
		if ( ! is_wp_error( $cats ) && $cats ) { $facts[] = 'Category: ' . implode( ', ', $cats ); }
		$sess = $m( '_mdv_sessions' );
		if ( is_string( $sess ) ) { $sess = json_decode( $sess, true ); }
		if ( is_array( $sess ) && $sess ) {
			$dates = array();
			foreach ( array_slice( $sess, 0, 8 ) as $se ) {
				if ( is_array( $se ) ) { $dates[] = trim( implode( ', ', array_filter( array_map( function ( $v ) { return is_scalar( $v ) ? (string) $v : ''; }, array_diff_key( $se, array( 'id' => 1, 'meeting_url' => 1, 'url' => 1 ) ) ) ) ) ); }
			}
			$dates = array_filter( $dates );
			if ( $dates ) { $facts[] = 'Upcoming sessions: ' . implode( '; ', $dates ); }
		}
		foreach ( array( '_mdv_outcomes' => 'You will learn', '_mdv_lessons' => 'Modules' ) as $k => $label ) {
			$v = $m( $k );
			if ( is_string( $v ) && '' !== $v && ( $j = json_decode( $v, true ) ) ) { $v = $j; }
			if ( is_array( $v ) ) { $v = implode( '; ', array_filter( array_map( function ( $x ) { return is_array( $x ) ? ( $x['title'] ?? reset( $x ) ) : $x; }, $v ), 'is_string' ) ); }
			if ( is_string( $v ) && '' !== trim( $v ) ) { $facts[] = $label . ': ' . mdv_ai_clean( $v ); }
		}
		$body     = mdv_ai_clean( $c->post_excerpt . ' ' . $c->post_content );
		$chunks[] = array(
			'type'  => 'course',
			'title' => $c->post_title,
			'url'   => get_permalink( $c ),
			'text'  => trim( implode( '. ', $facts ) . '. ' . $body ),
		);
	}

	// Website pages — rendered, so shortcode-built pages (FAQs, About, Contact…) are included.
	if ( ! empty( $s['include_pages'] ) ) {
		$skip  = array_filter( array_map( 'trim', explode( ',', strtolower( $s['exclude'] ) ) ) );
		$pages = get_posts( array( 'post_type' => 'page', 'posts_per_page' => 60, 'post_status' => 'publish' ) );
		foreach ( $pages as $p ) {
			if ( in_array( $p->post_name, $skip, true ) ) { continue; }
			$GLOBALS['post'] = $p;
			setup_postdata( $p );
			$html = do_shortcode( $p->post_content );
			wp_reset_postdata();
			$text = mdv_ai_clean( $html );
			if ( mb_strlen( $text ) < 40 ) { continue; }
			// Split long pages into ~900-character pieces so answers stay focused.
			foreach ( mdv_ai_split( $text, 900 ) as $i => $piece ) {
				$chunks[] = array( 'type' => 'page', 'title' => $p->post_title . ( $i ? ' (' . ( $i + 1 ) . ')' : '' ), 'url' => get_permalink( $p ), 'text' => $piece );
			}
		}
	}

	update_option( 'mdv_ai_kb', array( 'built' => time(), 'chunks' => $chunks ), false );
	return $chunks;
}

function mdv_ai_split( $text, $max ) {
	$sentences = preg_split( '/(?<=[.!?])\s+/u', $text );
	$out       = array();
	$cur       = '';
	foreach ( $sentences as $se ) {
		if ( mb_strlen( $cur ) + mb_strlen( $se ) > $max && '' !== $cur ) { $out[] = $cur; $cur = ''; }
		$cur .= ( '' === $cur ? '' : ' ' ) . $se;
	}
	if ( '' !== $cur ) { $out[] = $cur; }
	return $out;
}

function mdv_ai_kb() {
	$kb = get_option( 'mdv_ai_kb' );
	if ( ! is_array( $kb ) || empty( $kb['chunks'] ) ) {
		return mdv_ai_build_kb();
	}
	return $kb['chunks'];
}

// Content changed → rebuild on next question.
foreach ( array( 'save_post_page', 'save_post_hs_course', 'deleted_post', 'edited_hs_course_category' ) as $hook ) {
	add_action( $hook, function () { delete_option( 'mdv_ai_kb' ); } );
}
add_action( 'update_option_mdv_ai_settings', function () { delete_option( 'mdv_ai_kb' ); } );

/* ------------------------------------------------------------------ *
 * Retrieval
 * ------------------------------------------------------------------ */
function mdv_ai_terms( $text ) {
	static $stop = null;
	if ( null === $stop ) {
		$stop = array_flip( explode( ' ', 'a an the and or but if of to in on at for with by from is are was were be been do does did can could i you we our your my me it this that these those what which who how when where why there here have has had will would should about any some all more most not no yes please tell want like know get need course courses training' ) );
	}
	preg_match_all( '/[\p{L}\p{N}]{2,}/u', mb_strtolower( $text ), $m );
	$terms = array();
	foreach ( $m[0] as $w ) {
		if ( isset( $stop[ $w ] ) ) { continue; }
		$terms[] = strlen( $w ) > 4 ? preg_replace( '/(ing|ed|es|s)$/', '', $w ) : $w;
	}
	return array_unique( $terms );
}

function mdv_ai_score( $terms, $title, $text ) {
	$t = mb_strtolower( $title );
	$b = mb_strtolower( $text );
	$s = 0;
	foreach ( $terms as $w ) {
		if ( false !== mb_strpos( $t, $w ) ) { $s += 3; }
		if ( false !== mb_strpos( $b, $w ) ) { $s += 1 + min( 2, substr_count( $b, $w ) / 4 ); }
	}
	return $s;
}

function mdv_ai_search( $question, $limit = 5 ) {
	$terms = mdv_ai_terms( $question );
	if ( ! $terms ) { return array(); }
	$hits = array();
	foreach ( mdv_ai_kb() as $c ) {
		$sc = mdv_ai_score( $terms, $c['title'], $c['text'] );
		if ( $sc > 0 ) { $c['score'] = $sc; $hits[] = $c; }
	}
	usort( $hits, function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
	return array_slice( $hits, 0, $limit );
}

function mdv_ai_best_qa( $question ) {
	$terms = mdv_ai_terms( $question );
	$best  = null;
	$top   = 0;
	foreach ( mdv_ai_settings()['qa'] as $qa ) {
		if ( empty( $qa['q'] ) || empty( $qa['a'] ) ) { continue; }
		$qt = mdv_ai_terms( $qa['q'] . ' ' . ( $qa['k'] ?? '' ) );
		if ( ! $qt ) { continue; }
		$score = count( array_intersect( $terms, $qt ) ) / max( 1, min( count( $qt ), count( $terms ) ) );
		if ( $score > $top ) { $top = $score; $best = $qa; }
	}
	return $top >= 0.5 ? $best : null;
}

/* ------------------------------------------------------------------ *
 * Human hand-off
 * ------------------------------------------------------------------ */
function mdv_ai_wants_human( $q ) {
	return (bool) preg_match( '/\b(human|real person|a person|someone|somebody|agent|staff|representative|operator|speak (to|with)|talk (to|with)|call (me|you)|call back|phone (number|you)|contact (you|someone|the team)|manager|not a bot|live chat|whatsapp)\b/i', $q );
}

function mdv_ai_contact_actions() {
	$s     = mdv_ai_settings();
	$wa    = preg_replace( '/[^0-9]/', '', get_option( 'mdv_whatsapp_number', '35699764900' ) );
	$out   = array();
	if ( $wa ) { $out[] = array( 'label' => 'WhatsApp us', 'url' => 'https://wa.me/' . $wa . '?text=' . rawurlencode( "Hi I&G Training Academy, I'd like to speak with someone." ), 'kind' => 'wa' ); }
	if ( $s['phone'] ) { $out[] = array( 'label' => 'Call ' . $s['phone'], 'url' => 'tel:' . preg_replace( '/[^0-9+]/', '', $s['phone'] ), 'kind' => 'call' ); }
	if ( $s['email'] ) { $out[] = array( 'label' => 'Email ' . $s['email'], 'url' => 'mailto:' . $s['email'], 'kind' => 'mail' ); }
	$out[] = array( 'label' => 'Contact form', 'url' => home_url( '/contact/' ), 'kind' => 'link' );
	return $out;
}

/* ------------------------------------------------------------------ *
 * Question log (last 200) — shows the admin what people ask
 * ------------------------------------------------------------------ */
function mdv_ai_log( $q, $how ) {
	$log = get_option( 'mdv_ai_log', array() );
	if ( ! is_array( $log ) ) { $log = array(); }
	array_unshift( $log, array( 't' => time(), 'q' => $q, 'how' => $how ) );
	update_option( 'mdv_ai_log', array_slice( $log, 0, 200 ), false );
}

/* ------------------------------------------------------------------ *
 * Answer
 * ------------------------------------------------------------------ */
function mdv_ai_answer( $question ) {
	$s = mdv_ai_settings();

	if ( mdv_ai_wants_human( $question ) ) {
		mdv_ai_log( $question, 'handoff' );
		$text = $s['handoff_text'] . ( $s['hours'] ? ' (' . $s['hours'] . ')' : '' );
		return array( 'reply' => $text, 'actions' => mdv_ai_contact_actions(), 'handoff' => true );
	}

	$qa   = mdv_ai_best_qa( $question );
	$hits = mdv_ai_search( $question, 5 );

	// 1) AI model, if a key is set — grounded on the knowledge base.
	$api_key = get_option( 'mdv_gemini_api_key', '' );
	if ( $api_key ) {
		$ctx = array();
		foreach ( $s['qa'] as $x ) { if ( ! empty( $x['q'] ) && ! empty( $x['a'] ) ) { $ctx[] = 'Q: ' . $x['q'] . "\nA: " . $x['a']; } }
		if ( trim( $s['notes'] ) ) { $ctx[] = "Admin notes:\n" . trim( $s['notes'] ); }
		$catalogue = array();
		foreach ( mdv_ai_kb() as $c ) { if ( 'course' === $c['type'] ) { $catalogue[] = '- ' . $c['title'] . ' — ' . mb_substr( $c['text'], 0, 160 ); } }
		$ctx[] = "Course catalogue:\n" . implode( "\n", $catalogue );
		foreach ( $hits as $h ) { $ctx[] = '[' . $h['title'] . ' — ' . $h['url'] . "]\n" . mb_substr( $h['text'], 0, 1500 ); }

		$system = 'You are the friendly assistant of I&G Training Academy (health & safety training in Malta and Gozo). '
			. 'Answer ONLY from the website information below. Be concise (max 4 short sentences), warm and specific; mention prices, dates and formats when relevant. '
			. 'If the answer is not in the information, say you are not sure and reply with exactly the token [HANDOFF] at the end. '
			. 'If the visitor asks for a person, a call or a human, reply with [HANDOFF]. Never invent prices, dates or policies. Plain text only, no markdown.';
		$res = wp_remote_post( 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent', array(
			'headers' => array( 'Content-Type' => 'application/json', 'x-goog-api-key' => $api_key ),
			'timeout' => 20,
			'body'    => wp_json_encode( array(
				'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
				'contents'          => array( array( 'role' => 'user', 'parts' => array( array( 'text' => "WEBSITE INFORMATION:\n" . implode( "\n\n", $ctx ) . "\n\nVISITOR QUESTION: " . $question ) ) ) ),
				'generationConfig'  => array( 'temperature' => 0.3, 'maxOutputTokens' => 400 ),
			) ),
		) );
		if ( ! is_wp_error( $res ) ) {
			$json = json_decode( wp_remote_retrieve_body( $res ), true );
			$text = trim( (string) ( $json['candidates'][0]['content']['parts'][0]['text'] ?? '' ) );
			if ( '' !== $text ) {
				$handoff = false !== strpos( $text, '[HANDOFF]' );
				$text    = trim( str_replace( '[HANDOFF]', '', $text ) );
				mdv_ai_log( $question, $handoff ? 'not found' : 'ai' );
				$links = array();
				foreach ( array_slice( $hits, 0, 2 ) as $h ) { if ( $h['score'] >= 3 ) { $links[] = array( 'label' => preg_replace( '/ \(\d+\)$/', '', $h['title'] ), 'url' => $h['url'], 'kind' => 'link' ); } }
				return array( 'reply' => $text ?: $s['fallback'], 'actions' => $handoff ? mdv_ai_contact_actions() : $links, 'handoff' => $handoff );
			}
		}
	}

	// 2) Admin-written Q&A.
	if ( $qa ) {
		mdv_ai_log( $question, 'q&a' );
		return array( 'reply' => $qa['a'], 'actions' => array(), 'handoff' => false );
	}

	// 3) Best matching passage from the website.
	if ( $hits && $hits[0]['score'] >= 3 ) {
		$top   = $hits[0];
		$terms = mdv_ai_terms( $question );
		$sents = preg_split( '/(?<=[.!?])\s+/u', $top['text'] );
		$rank  = array();
		foreach ( $sents as $i => $se ) { $rank[ $i ] = mdv_ai_score( $terms, '', $se ); }
		arsort( $rank );
		$pick = array_slice( array_keys( array_filter( $rank ) ), 0, 3 );
		sort( $pick );
		$reply = $pick ? implode( ' ', array_map( function ( $i ) use ( $sents ) { return $sents[ $i ]; }, $pick ) ) : mb_substr( $top['text'], 0, 300 ) . '…';
		$links = array();
		foreach ( array_slice( $hits, 0, 3 ) as $h ) {
			$label = preg_replace( '/ \(\d+\)$/', '', $h['title'] );
			if ( $h['score'] >= 3 && ! in_array( $label, wp_list_pluck( $links, 'label' ), true ) ) { $links[] = array( 'label' => $label, 'url' => $h['url'], 'kind' => 'link' ); }
		}
		mdv_ai_log( $question, 'website' );
		return array( 'reply' => $reply, 'actions' => $links, 'handoff' => false );
	}

	// 4) Nothing found → hand off to a person.
	mdv_ai_log( $question, 'not found' );
	return array( 'reply' => $s['fallback'], 'actions' => mdv_ai_contact_actions(), 'handoff' => true );
}

/* ------------------------------------------------------------------ *
 * Admin page: I&G Academy → AI Assistant
 * ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_submenu_page( MDV_ADMIN_MENU, __( 'AI Assistant', 'mdv-safety' ), __( 'AI Assistant', 'mdv-safety' ), 'manage_options', 'mdv-ai-assistant', 'mdv_render_ai_admin_page' );
}, 11 );

add_action( 'admin_post_mdv_ai_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed' ); }
	check_admin_referer( 'mdv_ai_save' );
	$p  = wp_unslash( $_POST );
	$qa = array();
	foreach ( (array) ( $p['qa_q'] ?? array() ) as $i => $q ) {
		$q = sanitize_text_field( $q );
		$a = sanitize_textarea_field( $p['qa_a'][ $i ] ?? '' );
		$k = sanitize_text_field( $p['qa_k'][ $i ] ?? '' );
		if ( $q && $a ) { $qa[] = array( 'q' => $q, 'a' => $a, 'k' => $k ); }
	}
	update_option( 'mdv_ai_settings', array(
		'greeting'      => sanitize_textarea_field( $p['greeting'] ?? '' ),
		'notes'         => sanitize_textarea_field( $p['notes'] ?? '' ),
		'qa'            => $qa,
		'include_pages' => empty( $p['include_pages'] ) ? 0 : 1,
		'exclude'       => sanitize_text_field( $p['exclude'] ?? '' ),
		'handoff_text'  => sanitize_textarea_field( $p['handoff_text'] ?? '' ),
		'phone'         => sanitize_text_field( $p['phone'] ?? '' ),
		'email'         => sanitize_email( $p['email'] ?? '' ),
		'hours'         => sanitize_text_field( $p['hours'] ?? '' ),
		'fallback'      => sanitize_textarea_field( $p['fallback'] ?? '' ),
	), false );
	mdv_ai_build_kb();
	wp_safe_redirect( admin_url( 'admin.php?page=mdv-ai-assistant&saved=1' ) );
	exit;
} );

add_action( 'admin_post_mdv_ai_rebuild', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed' ); }
	check_admin_referer( 'mdv_ai_rebuild' );
	mdv_ai_build_kb();
	wp_safe_redirect( admin_url( 'admin.php?page=mdv-ai-assistant&rebuilt=1#kb' ) );
	exit;
} );

add_action( 'admin_post_mdv_ai_clear_log', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed' ); }
	check_admin_referer( 'mdv_ai_clear_log' );
	delete_option( 'mdv_ai_log' );
	wp_safe_redirect( admin_url( 'admin.php?page=mdv-ai-assistant#log' ) );
	exit;
} );

function mdv_render_ai_admin_page() {
	$s     = mdv_ai_settings();
	$kbo   = get_option( 'mdv_ai_kb' );
	$kb    = is_array( $kbo ) && ! empty( $kbo['chunks'] ) ? $kbo : array( 'built' => time(), 'chunks' => mdv_ai_build_kb() );
	$log   = (array) get_option( 'mdv_ai_log', array() );
	$hasai = (bool) get_option( 'mdv_gemini_api_key', '' );
	$qa    = $s['qa'] ? $s['qa'] : array( array( 'q' => '', 'a' => '', 'k' => '' ) );
	$pages = array_unique( wp_list_pluck( $kb['chunks'], 'url' ) );
	$ncour = count( array_filter( $kb['chunks'], function ( $c ) { return 'course' === $c['type']; } ) );
	?>
	<div class="wrap mdvai">
		<style>
			.mdvai{max-width:1100px}.mdvai h1{display:flex;align-items:center;gap:.5rem}
			.mdvai .card{background:#fff;border:1px solid #e3e8f1;border-radius:14px;padding:20px 22px;margin:16px 0;max-width:none;box-shadow:0 1px 2px rgba(15,27,76,.04)}
			.mdvai .card h2{margin:0 0 4px;font-size:16px}.mdvai .card>p.d{margin:0 0 14px;color:#5b6478}
			.mdvai .stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
			.mdvai .stat{background:#f5f7fc;border-radius:12px;padding:14px}.mdvai .stat b{display:block;font-size:22px;color:#0f1b4c}.mdvai .stat span{color:#5b6478;font-size:12px}
			.mdvai label.f{display:block;font-weight:600;margin:12px 0 4px}.mdvai textarea,.mdvai input[type=text],.mdvai input[type=email]{width:100%}
			.mdvai .g2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.mdvai .g3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
			.mdvai .qa{border:1px solid #e3e8f1;border-radius:10px;padding:12px;margin-bottom:10px;position:relative;background:#fbfcfe}
			.mdvai .qa .rm{position:absolute;top:8px;right:8px}
			.mdvai table{width:100%;border-collapse:collapse}.mdvai td,.mdvai th{padding:8px;border-bottom:1px solid #eef1f6;text-align:left;vertical-align:top}
			.mdvai .tag{display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:600;background:#eef2ff;color:#2f5cff}
			.mdvai .tag.nf{background:#fee2e2;color:#b91c1c}.mdvai .tag.ho{background:#fef3c7;color:#92400e}.mdvai .tag.ok{background:#dcfce7;color:#166534}
			.mdvai .test{display:flex;gap:8px}.mdvai #mdvai-out{margin-top:12px;white-space:pre-wrap;background:#f5f7fc;border-radius:10px;padding:12px;display:none}
			@media(max-width:782px){.mdvai .stats,.mdvai .g2,.mdvai .g3{grid-template-columns:1fr 1fr}}@media(max-width:520px){.mdvai .stats,.mdvai .g2,.mdvai .g3{grid-template-columns:1fr}}
		</style>
		<h1><span class="dashicons dashicons-format-chat"></span> <?php esc_html_e( 'AI Assistant', 'mdv-safety' ); ?></h1>
		<hr class="wp-header-end" style="display:none">
		<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved. The knowledge base was rebuilt.', 'mdv-safety' ); ?></p></div><?php endif; ?>
		<?php if ( isset( $_GET['rebuilt'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Knowledge base rebuilt from the website.', 'mdv-safety' ); ?></p></div><?php endif; ?>

		<div class="card">
			<div class="stats">
				<div class="stat"><b><?php echo (int) $ncour; ?></b><span><?php esc_html_e( 'Courses learned', 'mdv-safety' ); ?></span></div>
				<div class="stat"><b><?php echo (int) count( $pages ) - $ncour; ?></b><span><?php esc_html_e( 'Website pages learned', 'mdv-safety' ); ?></span></div>
				<div class="stat"><b><?php echo (int) count( $s['qa'] ); ?></b><span><?php esc_html_e( 'Your Q&A answers', 'mdv-safety' ); ?></span></div>
				<div class="stat"><b><?php echo $hasai ? esc_html__( 'AI on', 'mdv-safety' ) : esc_html__( 'Basic', 'mdv-safety' ); ?></b><span><?php echo $hasai ? esc_html__( 'Gemini writes the answers', 'mdv-safety' ) : '<a href="' . esc_url( admin_url( 'admin.php?page=mdv-safety-settings' ) ) . '">' . esc_html__( 'Add a Gemini key for smarter answers', 'mdv-safety' ) . '</a>'; ?></span></div>
			</div>
		</div>

		<div class="card">
			<h2><?php esc_html_e( 'Try it', 'mdv-safety' ); ?></h2>
			<p class="d"><?php esc_html_e( 'Ask a question the way a visitor would and see the exact answer.', 'mdv-safety' ); ?></p>
			<div class="test"><input type="text" id="mdvai-q" placeholder="<?php esc_attr_e( 'e.g. How much is First Aid? / I want to speak with a human', 'mdv-safety' ); ?>"><button type="button" class="button button-primary" id="mdvai-ask"><?php esc_html_e( 'Ask', 'mdv-safety' ); ?></button></div>
			<div id="mdvai-out"></div>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mdv_ai_save"><?php wp_nonce_field( 'mdv_ai_save' ); ?>

			<div class="card">
				<h2><?php esc_html_e( 'Your questions & answers', 'mdv-safety' ); ?></h2>
				<p class="d"><?php esc_html_e( 'These answers are used first. Add anything visitors ask often, or correct an answer you did not like. Keywords (optional) help match different wordings.', 'mdv-safety' ); ?></p>
				<div id="mdvai-qa">
					<?php foreach ( $qa as $row ) : ?>
						<div class="qa">
							<button type="button" class="button-link rm" aria-label="Remove">✕</button>
							<div class="g2">
								<div><label class="f"><?php esc_html_e( 'Question', 'mdv-safety' ); ?></label><input type="text" name="qa_q[]" value="<?php echo esc_attr( $row['q'] ); ?>"></div>
								<div><label class="f"><?php esc_html_e( 'Keywords (optional)', 'mdv-safety' ); ?></label><input type="text" name="qa_k[]" value="<?php echo esc_attr( $row['k'] ?? '' ); ?>" placeholder="refund, cancel, money back"></div>
							</div>
							<label class="f"><?php esc_html_e( 'Answer', 'mdv-safety' ); ?></label><textarea name="qa_a[]" rows="2"><?php echo esc_textarea( $row['a'] ); ?></textarea>
						</div>
					<?php endforeach; ?>
				</div>
				<button type="button" class="button" id="mdvai-add">+ <?php esc_html_e( 'Add question', 'mdv-safety' ); ?></button>

				<label class="f"><?php esc_html_e( 'Extra knowledge (free text)', 'mdv-safety' ); ?></label>
				<textarea name="notes" rows="5" placeholder="<?php esc_attr_e( 'Anything the assistant should know that is not on the website: group discounts, parking, languages, opening hours…', 'mdv-safety' ); ?>"><?php echo esc_textarea( $s['notes'] ); ?></textarea>
			</div>

			<div class="card">
				<h2><?php esc_html_e( 'Talk to a person', 'mdv-safety' ); ?></h2>
				<p class="d"><?php esc_html_e( 'When someone asks for a human — or the assistant cannot answer — it shows WhatsApp, call, email and contact-form buttons.', 'mdv-safety' ); ?></p>
				<div class="g3">
					<div><label class="f"><?php esc_html_e( 'Phone', 'mdv-safety' ); ?></label><input type="text" name="phone" value="<?php echo esc_attr( $s['phone'] ); ?>"></div>
					<div><label class="f"><?php esc_html_e( 'Email', 'mdv-safety' ); ?></label><input type="email" name="email" value="<?php echo esc_attr( $s['email'] ); ?>"></div>
					<div><label class="f"><?php esc_html_e( 'Opening hours', 'mdv-safety' ); ?></label><input type="text" name="hours" value="<?php echo esc_attr( $s['hours'] ); ?>"></div>
				</div>
				<p class="description"><?php printf( esc_html__( 'WhatsApp number comes from %s.', 'mdv-safety' ), '<a href="' . esc_url( admin_url( 'admin.php?page=mdv-safety-settings' ) ) . '">Platform Settings</a>' ); ?></p>
				<div class="g2">
					<div><label class="f"><?php esc_html_e( 'Reply when a person is requested', 'mdv-safety' ); ?></label><textarea name="handoff_text" rows="2"><?php echo esc_textarea( $s['handoff_text'] ); ?></textarea></div>
					<div><label class="f"><?php esc_html_e( 'Reply when no answer is found', 'mdv-safety' ); ?></label><textarea name="fallback" rows="2"><?php echo esc_textarea( $s['fallback'] ); ?></textarea></div>
				</div>
				<label class="f"><?php esc_html_e( 'Welcome message', 'mdv-safety' ); ?></label><textarea name="greeting" rows="2"><?php echo esc_textarea( $s['greeting'] ); ?></textarea>
			</div>

			<div class="card" id="kb">
				<h2><?php esc_html_e( 'What it learned from the website', 'mdv-safety' ); ?></h2>
				<p class="d"><?php printf( esc_html__( 'Updated automatically whenever a course or page is saved. Last built: %s.', 'mdv-safety' ), esc_html( wp_date( 'j M Y, H:i', $kb['built'] ) ) ); ?></p>
				<label><input type="checkbox" name="include_pages" value="1" <?php checked( $s['include_pages'] ); ?>> <?php esc_html_e( 'Learn from all website pages (not only courses)', 'mdv-safety' ); ?></label>
				<label class="f"><?php esc_html_e( 'Skip these pages (slugs, comma separated)', 'mdv-safety' ); ?></label><input type="text" name="exclude" value="<?php echo esc_attr( $s['exclude'] ); ?>">
				<details style="margin-top:12px"><summary style="cursor:pointer;font-weight:600"><?php printf( esc_html__( 'Show %d sources', 'mdv-safety' ), count( $kb['chunks'] ) ); ?></summary>
					<table><thead><tr><th><?php esc_html_e( 'Source', 'mdv-safety' ); ?></th><th><?php esc_html_e( 'Preview', 'mdv-safety' ); ?></th></tr></thead><tbody>
					<?php foreach ( $kb['chunks'] as $c ) : ?>
						<tr><td style="width:28%"><span class="tag <?php echo 'course' === $c['type'] ? 'ok' : ''; ?>"><?php echo esc_html( $c['type'] ); ?></span><br><a href="<?php echo esc_url( $c['url'] ); ?>" target="_blank"><?php echo esc_html( $c['title'] ); ?></a></td><td><?php echo esc_html( mb_substr( $c['text'], 0, 220 ) ); ?>…</td></tr>
					<?php endforeach; ?>
					</tbody></table>
				</details>
			</div>

			<p><button class="button button-primary button-hero"><?php esc_html_e( 'Save assistant', 'mdv-safety' ); ?></button></p>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:-8px">
			<input type="hidden" name="action" value="mdv_ai_rebuild"><?php wp_nonce_field( 'mdv_ai_rebuild' ); ?>
			<button class="button"><?php esc_html_e( 'Rebuild knowledge base now', 'mdv-safety' ); ?></button>
		</form>

		<div class="card" id="log">
			<h2><?php esc_html_e( 'What visitors asked', 'mdv-safety' ); ?></h2>
			<p class="d"><?php esc_html_e( 'Questions marked "not found" are good candidates for a new Q&A answer above.', 'mdv-safety' ); ?></p>
			<?php if ( ! $log ) : ?><p><?php esc_html_e( 'No questions yet.', 'mdv-safety' ); ?></p><?php else : ?>
				<table><tbody>
				<?php foreach ( array_slice( $log, 0, 50 ) as $l ) :
					$cls = array( 'not found' => 'nf', 'handoff' => 'ho' )[ $l['how'] ] ?? 'ok'; ?>
					<tr><td style="width:130px;color:#5b6478"><?php echo esc_html( wp_date( 'j M, H:i', $l['t'] ) ); ?></td><td><?php echo esc_html( $l['q'] ); ?></td><td style="width:110px"><span class="tag <?php echo esc_attr( $cls ); ?>"><?php echo esc_html( $l['how'] ); ?></span></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px"><input type="hidden" name="action" value="mdv_ai_clear_log"><?php wp_nonce_field( 'mdv_ai_clear_log' ); ?><button class="button-link"><?php esc_html_e( 'Clear list', 'mdv-safety' ); ?></button></form>
			<?php endif; ?>
		</div>

		<template id="mdvai-row"><div class="qa"><button type="button" class="button-link rm" aria-label="Remove">✕</button><div class="g2"><div><label class="f">Question</label><input type="text" name="qa_q[]"></div><div><label class="f">Keywords (optional)</label><input type="text" name="qa_k[]"></div></div><label class="f">Answer</label><textarea name="qa_a[]" rows="2"></textarea></div></template>
		<script>
		(function(){
			var wrap=document.getElementById('mdvai-qa');
			document.getElementById('mdvai-add').onclick=function(){wrap.appendChild(document.getElementById('mdvai-row').content.cloneNode(true));wrap.lastElementChild.querySelector('input').focus();};
			wrap.addEventListener('click',function(e){if(e.target.classList.contains('rm')){var r=e.target.closest('.qa');if(wrap.children.length>1){r.remove();}else{r.querySelectorAll('input,textarea').forEach(function(i){i.value='';});}}});
			var out=document.getElementById('mdvai-out'),q=document.getElementById('mdvai-q');
			function ask(){if(!q.value.trim())return;out.style.display='block';out.textContent='…';
				fetch(<?php echo wp_json_encode( esc_url_raw( rest_url( 'mdv/v1/ai-chat' ) ) ); ?>,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({message:q.value})})
				.then(function(r){return r.json();}).then(function(d){out.textContent=(d.reply||'')+((d.actions||[]).length?'\n\nButtons: '+d.actions.map(function(a){return a.label;}).join(' · '):'');});}
			document.getElementById('mdvai-ask').onclick=ask;q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();ask();}});
		})();
		</script>
	</div>
	<?php
}
