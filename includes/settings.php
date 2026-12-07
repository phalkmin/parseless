<?php
/**
 * Settings helpers.
 *
 * @package WP_Parseless
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gets default plugin settings.
 *
 * @return array<string, mixed>
 */
function md4ai_get_default_settings(): array {
	return array(
		'detection_mode'                   => 'both',
		'query_param_name'                 => 'format',
		'bot_list'                         => '',
		'extra_bots'                       => '',
		'blocked_bots'                     => '',
		'rate_limit_enabled'               => false,
		'rate_limit_per_minute'            => 60,
		'rate_limit_unverified_per_minute' => 10,
		'verify_bots'                      => false,
		'client_ip_header'                 => 'remote_addr',
		'cache_ttl'                        => DAY_IN_SECONDS,
		'enabled_post_types'               => array(),
		'llmstxt_enabled'                  => true,
		'llmstxt_max_posts'                => 100,
		'sitemap_enabled'                  => true,
		'okf_enabled'                      => false,
		'okf_endpoint'                     => 'okf',
		'okf_max_posts'                    => 500,
		'include_frontmatter'              => false,
		'include_schema'                   => false,
		'enable_logging'                   => false,
		'log_retention_days'               => 30,
		'log_unknown_uas'                  => true,
		'log_all_bot_traffic'              => false,
		'accept_negotiation'               => true,
		'md_suffix_enabled'                => true,
		'link_header_enabled'              => true,
		'html_link_tag_enabled'            => true,
		'content_signal_search'            => 'omit',
		'content_signal_ai_input'          => 'omit',
		'content_signal_ai_train'          => 'omit',
		'content_signals_boilerplate'      => false,
		'robots_ai_rules'                  => false,
		'rsl_enabled'                      => false,
		'rsl_permits'                      => 'train-ai',
		'rsl_payment_type'                 => 'attribution',
		'product_details_enabled'          => true,
		'product_cache_ttl'                => HOUR_IN_SECONDS,
	);
}

/**
 * Gets saved plugin settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function md4ai_get_settings(): array {
	$saved = get_option( 'md4ai_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), md4ai_get_default_settings() );
}

/**
 * Gets one plugin setting.
 *
 * @param string $key Setting key.
 * @return mixed
 */
function md4ai_get_setting( string $key ): mixed {
	return md4ai_get_settings()[ $key ] ?? md4ai_get_default_settings()[ $key ] ?? null;
}

/**
 * Moves a pre-1.2 bot list that only added to the old defaults into extra_bots, once.
 */
function md4ai_migrate_bot_list(): void {
	$saved = get_option( 'md4ai_settings' );
	if ( ! is_array( $saved ) || isset( $saved['extra_bots'] ) ) {
		return;
	}

	$saved['extra_bots'] = '';
	$list                = $saved['bot_list'] ?? '';
	$lines               = is_string( $list ) ? array_filter( array_map( 'trim', explode( "\n", $list ) ) ) : array();
	$lower               = array_map( 'strtolower', $lines );
	$until_0_9           = array( 'gptbot', 'chatgpt-user', 'oai-searchbot', 'claudebot', 'claude-user', 'anthropic-ai', 'perplexitybot', 'perplexity-user', 'ccbot', 'google-extended', 'applebot-extended', 'bytespider', 'meta-externalagent', 'cohere-ai' );

	// A list holding the whole former default set was seeded by "Add to bot list", not written as a replacement.
	if ( count( $until_0_9 ) === count( array_intersect( $until_0_9, $lower ) ) ) {
		$known               = array_map( 'strtolower', MD4AI_Detector::default_bot_list() );
		$saved['bot_list']   = '';
		$saved['extra_bots'] = implode( "\n", array_filter( $lines, static fn( string $line ): bool => ! in_array( strtolower( $line ), $known, true ) ) );
	}

	update_option( 'md4ai_settings', $saved );
}
