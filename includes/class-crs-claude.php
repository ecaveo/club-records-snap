<?php
/**
 * Thin Claude (Anthropic) API wrapper for vision-based OCR of Po10 screenshots.
 *
 * Uses the Messages API. The plugin POSTs each screenshot as a base64 image
 * along with a structured-extraction prompt; Claude returns a JSON document
 * describing every result row visible in the screenshot.
 *
 * Docs: https://docs.claude.com/en/docs/build-with-claude/vision
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_Claude {

	const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * Extract performances from a single screenshot.
	 *
	 * @param string $image_data  Raw image bytes (NOT base64 — we encode here).
	 * @param string $media_type  e.g. "image/png" or "image/jpeg".
	 * @param array  $context     Optional overrides: { event, sex, year }.
	 * @return array|WP_Error     { sex, year, event, rows: [...] } or WP_Error.
	 */
	public static function extract( $image_data, $media_type, array $context = array() ) {
		$settings = crs_get_settings();
		$api_key  = trim( $settings['claude_api_key'] );
		if ( ! $api_key ) {
			return new WP_Error( 'crs_claude_no_key', 'No Claude API key configured in Club Records Snap settings.' );
		}

		$prompt = self::build_prompt( $context );

		$body = array(
			'model'      => $settings['claude_model'],
			'max_tokens' => 2048,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type'   => 'image',
							'source' => array(
								'type'       => 'base64',
								'media_type' => $media_type,
								'data'       => base64_encode( $image_data ),
							),
						),
						array(
							'type' => 'text',
							'text' => $prompt,
						),
					),
				),
			),
		);

		$response = wp_remote_post( self::ENDPOINT, array(
			'timeout' => 60,
			'headers' => array(
				'x-api-key'         => $api_key,
				'anthropic-version' => '2023-06-01',
				'content-type'      => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		) );

		if ( is_wp_error( $response ) ) return $response;

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );

		if ( $code !== 200 ) {
			return new WP_Error( 'crs_claude_http', "Claude API returned HTTP {$code}: " . substr( $raw, 0, 500 ) );
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || empty( $decoded['content'][0]['text'] ) ) {
			return new WP_Error( 'crs_claude_bad_response', 'Claude response missing content. Raw: ' . substr( $raw, 0, 500 ) );
		}

		$text   = $decoded['content'][0]['text'];
		$parsed = self::parse_json_response( $text );
		if ( is_wp_error( $parsed ) ) return $parsed;

		// Stash the raw text alongside for the audit log.
		$parsed['_raw'] = $text;
		return $parsed;
	}

	/**
	 * Build the extraction prompt. Optional context overrides are appended.
	 */
	protected static function build_prompt( array $context ) {
		$ctx_lines = '';
		if ( ! empty( $context['sex'] ) )   $ctx_lines .= "\n- Sex: " . $context['sex'];
		if ( ! empty( $context['year'] ) )  $ctx_lines .= "\n- Year: " . (int) $context['year'];
		if ( ! empty( $context['event'] ) ) $ctx_lines .= "\n- Event: " . $context['event'];

		return <<<PROMPT
You are extracting athletics performance data from a Power of 10 club rankings screenshot.

The screenshot will typically show a header line like "100 Overall Women 2024" followed by a table of results. The table columns are typically: Rank, Name, Age tag, PB badge, Performance, Wind, PB, Year, Coach, Venue, Date.

Some athletes have multiple stacked performance rows under their name — treat each stacked line as a separate row but keep the same athlete_name.

Return ONLY a single JSON object (no markdown, no explanation, no code fences) with this shape:

{
  "event": "<event name parsed from header, e.g. '100', 'Mile', 'High Jump'>",
  "sex": "F" or "M",
  "year": <integer year from header>,
  "rows": [
    {
      "rank": <integer or null>,
      "athlete_name": "<just the name, no age tag>",
      "age_group": "<one of: U14, U16, U18, U20, SEN, V35, V40, V45, V50, V55, V60, V65, V70, V75, V80 — if there is no age tag, use SEN>",
      "performance": "<performance string, keep trailing 'i' for indoor>",
      "wind": "<wind value as shown, e.g. '1.2', '-0.9', 'w2.4' — empty string if not applicable>",
      "is_pb": <true/false>,
      "venue": "<venue text>",
      "date_dd_mmm": "<date as shown, e.g. '26 Apr' — combine with the year>"
    }
  ]
}{$ctx_lines}

If a field is not visible, use null (or empty string for wind/venue). If the screenshot contains no results table, return {"rows": []}.

JSON object only. No other text.
PROMPT;
	}

	/**
	 * Parse Claude's text response into a structured array.
	 * Tolerates markdown code fences if the model included them.
	 */
	protected static function parse_json_response( $text ) {
		$text = trim( $text );
		// Strip ```json ... ``` fences if present.
		$text = preg_replace( '/^```(?:json)?\s*/i', '', $text );
		$text = preg_replace( '/\s*```$/', '', $text );

		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			// Try to find the first { ... } block.
			if ( preg_match( '/\{.*\}/s', $text, $m ) ) {
				$data = json_decode( $m[0], true );
			}
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'crs_claude_parse', 'Could not parse JSON from Claude response. First 300 chars: ' . substr( $text, 0, 300 ) );
		}
		// Normalise the shape.
		$data['event'] = isset( $data['event'] ) ? (string) $data['event'] : '';
		$data['sex']   = isset( $data['sex'] ) ? strtoupper( substr( (string) $data['sex'], 0, 1 ) ) : '';
		$data['year']  = isset( $data['year'] ) ? (int) $data['year'] : null;
		$data['rows']  = isset( $data['rows'] ) && is_array( $data['rows'] ) ? array_values( $data['rows'] ) : array();
		return $data;
	}

	/**
	 * Quick connectivity test. POSTs a tiny no-op prompt and returns true/WP_Error.
	 */
	public static function test_connection() {
		$settings = crs_get_settings();
		$api_key  = trim( $settings['claude_api_key'] );
		if ( ! $api_key ) {
			return new WP_Error( 'crs_claude_no_key', 'No API key set.' );
		}
		$response = wp_remote_post( self::ENDPOINT, array(
			'timeout' => 20,
			'headers' => array(
				'x-api-key'         => $api_key,
				'anthropic-version' => '2023-06-01',
				'content-type'      => 'application/json',
			),
			'body'    => wp_json_encode( array(
				'model'      => $settings['claude_model'],
				'max_tokens' => 16,
				'messages'   => array( array( 'role' => 'user', 'content' => 'Reply with just the word OK.' ) ),
			) ),
		) );
		if ( is_wp_error( $response ) ) return $response;
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code !== 200 ) {
			return new WP_Error( 'crs_claude_http', "HTTP {$code}: " . substr( wp_remote_retrieve_body( $response ), 0, 300 ) );
		}
		return true;
	}
}
