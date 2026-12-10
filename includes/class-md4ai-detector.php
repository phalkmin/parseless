<?php
/**
 * Request and post eligibility detection.
 *
 * @package WP_Parseless
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects Markdown requests and servable posts.
 */
class MD4AI_Detector {

	/**
	 * Default bot User-Agent substrings.
	 *
	 * @var string[]
	 */
	private static array $default_bot_list = array(
		'GPTBot',
		'ChatGPT-User',
		'OAI-SearchBot',
		'ClaudeBot',
		'Claude-User',
		'Claude-SearchBot',
		'anthropic-ai',
		'PerplexityBot',
		'Perplexity-User',
		'CCBot',
		'Google-Extended',
		'Applebot-Extended',
		'Bytespider',
		'Meta-ExternalAgent',
		'Meta-ExternalFetcher',
		'cohere-ai',
		'Amazonbot',
		'DuckAssistBot',
		'MistralAI-User',
		'MistralAI-Index',
		'MistralAI-Training',
		'Meta-WebIndexer',
		'Amzn-SearchBot',
		'Amzn-User',
		'Google-GeminiNotebook',
		'Google-CloudVertexBot',
		'Google-Agent',
		'ShapBot',
		'Shap-User',
	);

	/**
	 * Browser agents: logged by name, but a UA match alone never switches them to Markdown.
	 *
	 * @var string[]
	 */
	private const HTML_ONLY_BOTS = array( 'Google-Agent' );

	/**
	 * Post meta keys whose value can flip is_post_servable().
	 *
	 * @var string[]
	 */
	public const NOINDEX_META_KEYS = array(
		'_yoast_wpseo_meta-robots-noindex',
		'rank_math_robots',
		'_genesis_noindex',
		'_seopress_robots_index',
		self::EXCLUDE_META_KEY,
	);

	/**
	 * Per-post "Exclude from AI" flag, set from the ParseLess metabox.
	 */
	public const EXCLUDE_META_KEY = '_md4ai_exclude';

	/**
	 * Whether the request URI ended in ".md" before routing.
	 *
	 * @var bool
	 */
	private static bool $md_suffix = false;

	/**
	 * Records that this request arrived as a ".md" URL.
	 */
	public static function flag_md_suffix(): void {
		self::$md_suffix = true;
	}

	/**
	 * Whether this request arrived as a ".md" URL.
	 *
	 * @return bool
	 */
	public static function md_suffix_requested(): bool {
		return self::$md_suffix;
	}

	/**
	 * Determines whether the current request User-Agent matches a configured bot.
	 *
	 * @return bool
	 */
	public static function is_bot_request(): bool {
		return '' !== self::matched_bot();
	}

	/**
	 * Returns the first configured bot token found in the request User-Agent.
	 *
	 * @return string Empty when none matches.
	 */
	private static function matched_bot(): string {
		$ua = md4ai_current_ua();
		if ( '' === $ua ) {
			return '';
		}

		foreach ( self::get_bot_list() as $bot ) {
			if ( false !== stripos( $ua, (string) $bot ) ) {
				return (string) $bot;
			}
		}
		return '';
	}

	/**
	 * Whether the request User-Agent is a browser agent that keeps the HTML page.
	 *
	 * @return bool
	 */
	private static function is_html_only_request(): bool {
		$ua = md4ai_current_ua();
		foreach ( self::HTML_ONLY_BOTS as $token ) {
			if ( false !== stripos( $ua, $token ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Determines whether the request's Accept header prefers Markdown.
	 *
	 * @return bool
	 */
	public static function accepts_markdown(): bool {
		if ( ! md4ai_get_setting( 'accept_negotiation' ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed into floats below, never output.
		$accept = (string) wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' );
		if ( '' === $accept ) {
			return false;
		}

		$q = self::parse_accept( $accept );
		if ( null === $q || ! isset( $q['text/markdown'] ) || $q['text/markdown'] <= 0.0 ) {
			return false;
		}

		$html = $q['text/html'] ?? 0.0;
		return $q['text/markdown'] >= $html;
	}

	/**
	 * Parses an Accept header into explicit media type => q-value pairs.
	 *
	 * @param string $accept Raw Accept header value.
	 * @return array<string, float>|null Null when the header is malformed.
	 */
	private static function parse_accept( string $accept ): ?array {
		$out = array();
		foreach ( explode( ',', $accept ) as $part ) {
			$params = explode( ';', $part );
			$type   = strtolower( trim( (string) array_shift( $params ) ) );
			if ( '' === $type || false !== strpos( $type, '*' ) ) {
				continue;
			}

			$quality = 1.0;
			foreach ( $params as $param ) {
				$pair = explode( '=', $param, 2 );
				if ( 2 !== count( $pair ) || 'q' !== strtolower( trim( $pair[0] ) ) ) {
					continue;
				}
				if ( ! is_numeric( trim( $pair[1] ) ) ) {
					return null;
				}
				$quality = (float) trim( $pair[1] );
			}

			$out[ $type ] = $quality;
		}

		return $out;
	}

	/**
	 * Returns why the current request should receive Markdown, if it should.
	 *
	 * @return string One of 'query', 'suffix', 'accept', 'ua', or '' for none.
	 */
	public static function trigger(): string {
		$detection_mode = md4ai_get_setting( 'detection_mode' );

		if ( 'ua' !== $detection_mode ) {
			$param_name = (string) md4ai_get_setting( 'query_param_name' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only detection, no state change.
			$param_value = isset( $_GET[ $param_name ] ) ? sanitize_key( wp_unslash( $_GET[ $param_name ] ) ) : '';
			if ( 'md' === $param_value ) {
				return 'query';
			}
		}

		if ( self::md_suffix_requested() ) {
			return 'suffix';
		}

		if ( self::accepts_markdown() ) {
			return 'accept';
		}

		if ( 'query_param' === $detection_mode ) {
			return '';
		}

		return ( self::is_bot_request() && ! self::is_html_only_request() ) ? 'ua' : '';
	}

	/**
	 * Returns the bot identifier to log for the current request.
	 *
	 * @return string Bot UA substring, "manual" for an explicit request, or "".
	 */
	public static function bot_name(): string {
		$bot = self::matched_bot();
		if ( '' !== $bot ) {
			return $bot;
		}

		$trigger = self::trigger();
		if ( 'query' === $trigger || 'suffix' === $trigger ) {
			return 'manual';
		}

		return 'accept' === $trigger ? 'accept' : '';
	}

	/**
	 * Extracts a reusable bot token from a full User-Agent string.
	 *
	 * @param string $ua Raw User-Agent header.
	 * @return string
	 */
	public static function extract_bot_token( string $ua ): string {
		$ua = trim( $ua );
		if ( '' === $ua ) {
			return '';
		}

		$browsers = array( 'mozilla', 'applewebkit', 'chrome', 'safari', 'gecko', 'version', 'edg', 'opr', 'mobile', 'firefox', 'crios', 'fxios' );
		if ( preg_match_all( '/([A-Za-z][A-Za-z0-9._-]{2,})\/[\w.-]+/', $ua, $products ) ) {
			foreach ( $products[1] as $product ) {
				if ( ! in_array( strtolower( $product ), $browsers, true ) ) {
					return $product;
				}
			}
		}

		if ( preg_match_all( '/\(([^)]+)\)/', $ua, $groups ) ) {
			foreach ( $groups[1] as $group ) {
				foreach ( array_map( 'trim', explode( ';', $group ) ) as $part ) {
					if ( preg_match( '/^([A-Za-z][A-Za-z0-9._-]{2,})$/', $part, $m ) && preg_match( '/bot|crawl|spider|agent|fetch|ai/i', $m[1] ) ) {
						return $m[1];
					}
				}
			}
		}

		if ( preg_match( '/^([A-Za-z][A-Za-z0-9._-]{2,})(?:\s|$)/', $ua, $lead ) && ! in_array( strtolower( $lead[1] ), $browsers, true ) ) {
			return $lead[1];
		}

		return $ua;
	}

	/**
	 * Determines whether the current request should receive Markdown.
	 *
	 * @return bool
	 */
	public static function should_serve(): bool {
		return '' !== self::trigger();
	}

	/**
	 * Returns the built-in default bot UA substrings, unfiltered.
	 *
	 * @return string[]
	 */
	public static function default_bot_list(): array {
		return self::$default_bot_list;
	}

	/**
	 * Returns the saved or default bot UA substrings plus the owner's additions, filtered.
	 *
	 * @return string[]
	 */
	public static function get_bot_list(): array {
		$saved = self::lines( md4ai_get_setting( 'bot_list' ) );
		$base  = empty( $saved ) ? self::$default_bot_list : $saved;
		$bots  = array();
		foreach ( array_merge( $base, self::lines( md4ai_get_setting( 'extra_bots' ) ) ) as $bot ) {
			$bots[ strtolower( $bot ) ] ??= $bot;
		}

		return array_values( apply_filters( 'md4ai_bot_list', array_values( $bots ) ) );
	}

	/**
	 * Returns the configured blocked-bot UA substring list.
	 *
	 * @return string[]
	 */
	public static function get_blocked_bot_list(): array {
		$bots = self::lines( md4ai_get_setting( 'blocked_bots' ) );
		if ( empty( $bots ) ) {
			return array();
		}

		return array_values( apply_filters( 'md4ai_blocked_bots', $bots ) );
	}

	/**
	 * Splits a textarea setting into trimmed, non-empty lines.
	 *
	 * @param mixed $value Raw setting value.
	 * @return string[]
	 */
	private static function lines( mixed $value ): array {
		if ( ! is_string( $value ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map( 'trim', explode( "\n", $value ) ),
				static fn( string $line ): bool => '' !== $line
			)
		);
	}

	/**
	 * Determines whether the current request's User-Agent is on the blocked list.
	 *
	 * @return bool
	 */
	public static function is_blocked_request(): bool {
		$blocked = self::get_blocked_bot_list();
		if ( empty( $blocked ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- UA used only for string matching, never in output
		$ua = wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		if ( '' === $ua ) {
			return false;
		}

		foreach ( $blocked as $bot ) {
			if ( false !== stripos( $ua, (string) $bot ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the matched heuristic token if the UA looks bot-like but is not on the configured list.
	 *
	 * @return string Empty string if no heuristic match.
	 */
	public static function unknown_ua_match(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ua = wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		if ( '' === $ua ) {
			return '';
		}

		if ( self::is_bot_request() ) {
			return '';
		}

		$tokens = apply_filters(
			'md4ai_unknown_ua_tokens',
			array( 'bot', 'crawler', 'spider', 'gpt', 'claude', 'anthropic', 'fetch', 'ai/' )
		);
		foreach ( $tokens as $token ) {
			if ( false !== stripos( $ua, (string) $token ) ) {
				return (string) $token;
			}
		}
		return '';
	}

	/**
	 * Determines whether a post can be served as Markdown.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	public static function is_post_servable( WP_Post $post ): bool {
		if ( 'publish' !== $post->post_status ) {
			return false;
		}
		$excluded = (array) apply_filters( 'md4ai_excluded_post_ids', array() );
		if ( in_array( (int) $post->ID, array_map( 'absint', $excluded ), true ) ) {
			return false;
		}
		if ( '' !== $post->post_password ) {
			return false;
		}
		if ( self::is_noindex( $post->ID ) ) {
			return false;
		}
		if ( self::is_excluded( $post->ID ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether the owner ticked "Exclude from AI" on this post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_excluded( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, self::EXCLUDE_META_KEY, true );
	}

	/**
	 * Checks common SEO plugin noindex flags.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function is_noindex( int $post_id ): bool {
		if ( class_exists( 'WPSEO_Meta' ) ) {
			$value = WPSEO_Meta::get_value( 'meta-robots-noindex', $post_id );
			if ( '1' === (string) $value ) {
				return true;
			}
		}
		if ( class_exists( 'RankMath' ) ) {
			$robots = get_post_meta( $post_id, 'rank_math_robots', true );
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				return true;
			}
		}
		if ( '1' === (string) get_post_meta( $post_id, '_genesis_noindex', true ) ) {
			return true;
		}
		if ( defined( 'SEOPRESS_VERSION' ) && 'yes' === get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
			return true;
		}
		return self::is_aioseo_noindex( $post_id );
	}

	/**
	 * Whether All in One SEO holds a per-post noindex override.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function is_aioseo_noindex( int $post_id ): bool {
		if ( ! function_exists( 'aioseo' ) ) {
			return false;
		}

		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- AIOSEO property.
		$reader = aioseo()->meta->metaData ?? null;
		if ( ! is_object( $reader ) || ! method_exists( $reader, 'getMetaData' ) ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		$meta = $reader->getMetaData( $post );

		return is_object( $meta )
			&& isset( $meta->robots_default, $meta->robots_noindex )
			&& ! $meta->robots_default
			&& $meta->robots_noindex;
	}
}
