<?php
/**
 * WooCommerce External Product Embed - API Client
 *
 * Connect to the external website's public WooCommerce Store API and get product information.
 *
 * @class 	WCEPE_API_Client
 * @version 4.0.0
 * @author 	Caleb Burks
 *
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCEPE_API_Client {

	/**
	 * Send a GET request to the Store API.
	 *
	 * @return array|WP_Error Decoded JSON response, or WP_Error on failure.
	 */
	private function request( $route, $args = array() ) {
		$settings  = get_option( 'wcepe_settings' );
		$store_url = isset( $settings['wcepe_store_url'] ) ? trim( $settings['wcepe_store_url'] ) : '';

		if ( '' === $store_url ) {
			return new WP_Error( 'wcepe_missing_store_url', __( 'Store Home URL is required.', 'woocommerce-external-product-embed' ) );
		}

		$url      = add_query_arg( rawurlencode_deep( $args ), trailingslashit( $store_url ) . 'wp-json/wc/store/v1/' . $route );
		$response = wp_remote_get( $url, array(
			'timeout' => 15,
			'headers' => array( 'Accept' => 'application/json' ),
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status < 200 || $status >= 300 ) {
			// Store API errors look like: { "code": "...", "message": "...", "data": { "status": 400 } }
			if ( isset( $body['code'], $body['message'] ) ) {
				return new WP_Error( $body['code'], $body['message'], array( 'status' => $status ) );
			}

			return new WP_Error( 'wcepe_http_error', sprintf( __( 'The external store responded with HTTP status %d.', 'woocommerce-external-product-embed' ), $status ), array( 'status' => $status ) );
		}

		if ( ! is_array( $body ) ) {
			return new WP_Error( 'wcepe_invalid_response', __( 'The external store did not return valid JSON.', 'woocommerce-external-product-embed' ), array( 'status' => $status ) );
		}

		return $body;
	}

	/**
	 * Test connection to external store.
	 *
	 * @return true|WP_Error
	 */
	public function test_connection() {
		// Try to get the latest product to test the connection.
		$result = $this->request( 'products', array( 'per_page' => 1 ) );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Get products.
	 *
	 * @return array|WP_Error
	 */
	public function get_products( $args = array() ) {
		$results = $this->request( 'products', $args );

		if ( is_wp_error( $results ) ) {
			return $results;
		}

		$products = array();
		foreach ( $results as $product ) {
			if ( is_array( $product ) ) {
				$products[] = $this->get_product_data( $product );
			}
		}

		return $products;
	}

	/**
	 * Get the data we need from a product.
	 */
	public function get_product_data( $product ) {
		// List of values we need from the API for a single product.
		$needed_data = apply_filters( 'wcepe_product_needed_data', array(
			'title'   => 'name',
			'image'   => array( 'src', 'name', 'alt' ),
			'price'   => 'price_html',
			'link'    => 'permalink',
			'rating'  => 'average_rating',
			'on_sale' => 'on_sale'
		) );

		$product_data = array();
		foreach ( $needed_data as $key => $value ) {
			if ( 'image' === $key ) {
				// Images need some special handeling. The Store API returns no images (not a placeholder) when a product has none.
				foreach ( $value as $attribute ) {
					$product_data[ 'image' ][ $attribute ] = $product['images'][0][ $attribute ] ?? '';
				}
			} else {
				$product_data[ $key ] = $product[ $value ];
			}
		}

		return apply_filters( 'wcepe_product_data',  $product_data );
	}

}
