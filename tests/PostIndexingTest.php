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
	public function test_search_filters_stale_chunks_before_full_build_cleanup(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'SQLite required for chunk query tests.' );
		}
		$db = new class {
			private $connection;
			public $prefix = '';
			public $posts  = 'posts';

			public function __construct() {
				$this->connection = new PDO( 'sqlite::memory:' );
			}

			public function exec( $sql ) {
				return $this->connection->exec( $sql );
			}

			public function prepare( $sql, $args ) {
				return vsprintf( $sql, (array) $args );
			}

			public function get_results( $sql ) {
				return $this->connection->query( $sql )->fetchAll( PDO::FETCH_OBJ );
			}

			public function get_col( $sql ) {
				return $this->connection->query( $sql )->fetchAll( PDO::FETCH_COLUMN );
			}

			public function delete( $table, $where, $format ) {
				return $this->exec( "DELETE FROM $table WHERE post_id = " . (int) $where['post_id'] );
			}
		};
		$db->exec( "CREATE TABLE posts (ID INTEGER, post_status TEXT, post_password TEXT, post_type TEXT);
			INSERT INTO posts VALUES (10,'publish','','post'), (20,'publish','0','page'), (30,'private','','product');
			CREATE TABLE chatbudgie_chunk_data (post_id INTEGER, chunk_id INTEGER, chunk_text TEXT);
			INSERT INTO chatbudgie_chunk_data VALUES (10,0,'visible'), (20,0,'protected'), (30,0,'private'), (40,0,'deleted');
			CREATE TABLE chatbudgie_index_meta AS SELECT post_id FROM chatbudgie_chunk_data" );

		$class   = new ReflectionClass( ChatBudgie::class );
		$plugin  = $class->newInstanceWithoutConstructor();
		$indexer = $this->createMock( \SuperBudgie\ChatBudgie\Vektor\Services\Indexer::class );
		$indexer->expects( $this->once() )->method( 'delete' )->with( '20_0' )->willReturn( true );
		$class->getProperty( 'indexer' )->setValue( $plugin, $indexer );
		$previous = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = $db;
		try {
			$ids = array( '10_0', '20_0', '30_0', '40_0' );
			$texts = $class->getMethod( 'get_chunk_texts' )->invoke( $plugin, $ids );
			$this->assertSame( array( '10_0' => 'visible' ), $texts );
			$plugin->execute_build_index();
			$this->assertEquals( array( 10, 30, 40 ), $db->get_col( 'SELECT post_id FROM chatbudgie_chunk_data ORDER BY post_id' ) );
			$this->assertEquals( array( 10, 30, 40 ), $db->get_col( 'SELECT post_id FROM chatbudgie_index_meta ORDER BY post_id' ) );
		} finally {
			$GLOBALS['wpdb'] = $previous;
		}
	}
}

if ( ! function_exists( 'esc_sql' ) ) {
	function esc_sql( $name ) {
		return $name;
	}
}

if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {
		public $post;
		public $posts = array();

		public function __construct( $args ) {
			if ( 1 === $args['paged'] && false !== ( $args['has_password'] ?? null ) ) {
				$this->posts[] = (object) array(
					'ID'            => 20,
					'post_type'     => 'page',
					'post_status'   => 'publish',
					'post_password' => '0',
				);
			}
		}

		public function have_posts() {
			return ! empty( $this->posts );
		}

		public function the_post() {
			$this->post = array_shift( $this->posts );
		}
	}
}

if ( ! function_exists( 'wp_reset_postdata' ) ) {
	function wp_reset_postdata() {}
}
