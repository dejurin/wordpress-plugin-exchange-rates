<?php

namespace Dejurin\ExchangeRates\Request;

if (!defined('ABSPATH')) {
    exit;
}

// use \Dejurin\ExchangeRates\Plugin;

class Request
{
    const MAX_RESPONSE_BYTES = 262144;

    private $api_url;

    public function __construct($api_url)
    {
        $this->api_url = $api_url;
    }

    public function data()
    {
		// Read one extra byte so a truncated, otherwise valid JSON body is rejected.
		$response = wp_remote_get(
			$this->api_url,
			array(
				'timeout'             => 15,
				'limit_response_size' => self::MAX_RESPONSE_BYTES + 1,
			)
		);

        if (is_wp_error($response)) {
            return [
                'status' => false,
                'data' => null,
                'error' => $response->get_error_message(),
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return [
                'status' => false,
                'data' => null,
                'error' => sprintf('HTTP response code %s.', $code),
            ];
        }

        $body = wp_remote_retrieve_body($response);
		if ( strlen( $body ) > self::MAX_RESPONSE_BYTES ) {
			return array(
				'status' => false,
				'data'   => null,
				'error'  => 'API response exceeds the 262144-byte limit.',
			);
		}
        if ('' === $body) {
            return [
                'status' => false,
                'data' => null,
                'error' => 'Empty response body.',
            ];
        }

        $data = json_decode($body, true);
        if (JSON_ERROR_NONE !== json_last_error()) {
            return [
                'status' => false,
                'data' => null,
                'error' => json_last_error_msg(),
            ];
        }

        return [
            'status' => true,
            'data' => $data,
            'error' => null,
        ];
    }
}
