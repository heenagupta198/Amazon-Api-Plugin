<?php
/**
 * Lightweight unit tests (run: php tests/UnitTest.php from plugin root).
 *
 * @package MMI_Content_Intelligence
 */

require_once __DIR__ . '/bootstrap.php';

final class MMI_CI_Unit_Test_Runner {

	private $failed = 0;

	public function run() {
		$this->assert_url_normalization();
		$this->assert_title_similarity();
		$this->assert_classification_bounds();

		if ( $this->failed > 0 ) {
			fwrite( STDERR, "FAILED: {$this->failed} assertion(s)\n" );
			exit( 1 );
		}

		echo "OK: all unit tests passed\n";
		exit( 0 );
	}

	private function assert_url_normalization() {
		$a = MMI_CI_Url_Normalizer::normalize( 'https://www.mymobileindia.com/article/?utm=1' );
		$b = MMI_CI_Url_Normalizer::normalize( 'http://www.mymobileindia.com/article/' );
		$this->assert( MMI_CI_Url_Normalizer::match( $a, $b ), 'URL match ignores query and trailing slash' );

		$hash = MMI_CI_Url_Normalizer::hash( 'https://www.mymobileindia.com/news/test' );
		$this->assert( 64 === strlen( $hash ), 'URL hash length' );
	}

	private function assert_title_similarity() {
		$high = MMI_CI_Scoring_Engine::title_similarity( 'Samsung Galaxy S25 launch date', 'Samsung Galaxy S25 launch date revealed' );
		$low  = MMI_CI_Scoring_Engine::title_similarity( 'Samsung Galaxy S25', 'Apple iPhone 16 review' );
		$this->assert( $high > $low, 'Similar titles score higher' );
		$this->assert( $high > 0.5, 'High similarity threshold' );
	}

	private function assert_classification_bounds() {
		$ref = new ReflectionClass( 'MMI_CI_Scoring_Engine' );
		$method = $ref->getMethod( 'classify' );
		$method->setAccessible( true );

		$thresholds = array( 'keep_indexed_min' => 70, 'improve_min' => 40 );
		$this->assert( 'keep_indexed' === $method->invoke( null, 85, $thresholds ), 'keep indexed' );
		$this->assert( 'improve_content' === $method->invoke( null, 55, $thresholds ), 'improve content' );
		$this->assert( 'manual_review' === $method->invoke( null, 20, $thresholds ), 'manual review' );
	}

	/**
	 * @param bool   $condition Condition.
	 * @param string $message Message.
	 */
	private function assert( $condition, $message ) {
		if ( ! $condition ) {
			++$this->failed;
			fwrite( STDERR, "Assertion failed: {$message}\n" );
		}
	}
}

( new MMI_CI_Unit_Test_Runner() )->run();