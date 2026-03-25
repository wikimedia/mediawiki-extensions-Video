<?php

/**
 * <videogallerypopulate> parser hook extension -- display a gallery of all
 * videos in a specific category
 *
 * @file
 * @ingroup Extensions
 */

use MediaWiki\Context\RequestContext;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Title\Title;

class VideoGalleryPopulateHooks {

	/**
	 * @param Parser $parser
	 */
	public static function onParserFirstCallInit( $parser ) {
		$parser->setHook( 'videogallerypopulate', self::renderVideoGalleryPopulate( ... ) );
	}

	/**
	 * @param string $input
	 * @param string[] $args
	 * @param Parser $parser
	 * @return string
	 * @suppress PhanUnusedPrivateMethodParameter Used as callback with fix signature
	 */
	private static function renderVideoGalleryPopulate( $input, $args, $parser ) {
		$parser->getOutput()->updateCacheExpiry( 0 );

		// @phan-suppress-next-line PhanPluginDuplicateConditionalNullCoalescing
		$category = ( isset( $args['category'] ) ) ? $args['category'] : '';
		$limit = ( isset( $args['limit'] ) ) ? intval( $args['limit'] ) : 10;

		if ( !$category ) {
			return '';
		}

		$category = $parser->recursivePreprocess( $category );
		$category_title = Title::newFromText( $category );
		if ( !( $category_title instanceof Title ) ) {
			return '';
		}

		// @todo FIXME: not overly i18n-friendly here...
		$category_title_secondary = Title::newFromText( $category . ' Videos' );
		if ( !( $category_title_secondary instanceof Title ) ) {
			return '';
		}

		$params = [];
		$params['ORDER BY'] = 'page_id';
		if ( $limit ) {
			$params['LIMIT'] = $limit;
		}

		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		if ( version_compare( MW_VERSION, '1.45', '<' ) ) {
			$res = $dbr->select(
				[ 'page', 'categorylinks' ],
				'page_title',
				[
					'cl_to' => [
						$category_title->getDBkey(),
						$category_title_secondary->getDBkey()
					],
					'page_namespace' => NS_VIDEO
				],
				__METHOD__,
				$params,
				[ 'categorylinks' => [ 'INNER JOIN', 'cl_from = page_id' ] ]
			);
		} else {
			$res = $dbr->select(
				[ 'page', 'categorylinks', 'linktarget' ],
				[ 'page_title', 'cl_target_id', 'lt_id', 'lt_title' ],
				[
					// @todo FIXME/CHECKME:
					// 1) do we also need 'lt_namespace' here to be set to something? And if so, what
					// should it be set to; 'lt_namespace' => NS_CATEGORY maybe?
					// 2) neither $category_title or $category_title_secondary are defined in a certain NS;
					// they should probably be using Title#makeTitle/makeTitleSafe instead of #newFromText
					// and define a certain NS (which, I guess, oughta be NS_CATEGORY)
					'lt_title' => [
						$category_title->getDBkey(),
						$category_title_secondary->getDBkey()
					],
					'page_namespace' => NS_VIDEO
				],
				__METHOD__,
				$params,
				[
					'categorylinks' => [ 'INNER JOIN', 'cl_from = page_id' ],
					'linktarget' => [ 'INNER JOIN', 'cl_target_id = lt_id' ]
				]
			);
		}

		$gallery = new VideoGallery();
		$gallery->setShowFilename( true );

		foreach ( $res as $row ) {
			$video = Video::newFromName( $row->page_title, RequestContext::getMain() );
			if ( $video ) {
				$gallery->add( $video );
			}
		}

		return $gallery->toHTML();
	}
}
