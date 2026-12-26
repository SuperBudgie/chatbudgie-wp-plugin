<?php

use PHPUnit\Framework\TestCase;
use SuperBudgie\ChatBudgie\ChatBudgie;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

require_once dirname( __DIR__ ) . '/class-chatbudgie.php';

final class PostIndexingTest extends TestCase {
	public function test_only_password_free_published_content_is_indexable(): void {
		$check = new ReflectionMethod( ChatBudgie::class, 'is_indexable_post' );
		foreach ( array( 'post', 'page', 'product' ) as $type ) {
			$post = (object) array(
				'post_type'     => $type,
				'post_status'   => 'publish',
				'post_password' => '',
			);
			$this->assertTrue( $check->invoke( null, $post ) );

			foreach ( array( 'secret', '0' ) as $password ) {
				$post->post_password = $password;
				$this->assertFalse( $check->invoke( null, $post ) );
			}

			$post->post_password = '';
			$post->post_status   = 'private';
			$this->assertFalse( $check->invoke( null, $post ) );
		}
	}
}
