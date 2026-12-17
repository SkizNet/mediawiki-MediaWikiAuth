<?php

namespace MediaWikiAuth;

use BadMethodCallException;
use Job;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MWException;

class PopulateImportedWatchlistJob extends Job {
	/**
	 * Construct a new watchlist import job.
	 *
	 * @param Title $title unused
	 * @param array $params Array of the format [
	 *     'username' => string username of the user whose watchlist is being modified
	 *     'pages' => array of objects to add to the watchlist. The objects have an 'ns', 'title',
	 *                and sometimes 'changed'
	 *                (ns is an int, title is the prefixed page name, changed is a datetime string)
	 * ]
	 */
	public function __construct( $title, $params ) {
		parent::__construct( 'populateImportedWatchlist', $title, $params );
	}

	public function run() {
		$user = User::newFromName( $this->params['username'] );
		if ( $user === null || $user->getId() === 0 ) {
			throw new BadMethodCallException(
				"Attempting to import watchlist pages for nonexistent user {$this->params['username']}."
			);
		}

		foreach ( $this->params['pages'] as $page ) {
			if ( $page->ns !== 0 ) {
				$parts = explode( ':', $page->title, 2 );
				$pageName = $parts[1];
			} else {
				$pageName = $page->title;
			}

			$title = Title::makeTitleSafe( $page->ns, $pageName );
			if ( $title === null ) {
				// do not error out import on invalid titles, as it could just mean that config
				// is different between our wiki and the external wiki such that this title isn't valid.
				continue;
			}

			$watchedItemStore = MediaWikiServices::getInstance()->getWatchedItemStore();
			$namespaceInfo = MediaWikiServices::getInstance()->getNamespaceInfo();
			$pages = [ $namespaceInfo->getSubjectPage( $title ) ];

			try {
				$pages[] = $namespaceInfo->getTalkPage( $title );
			} catch ( MWException $e ) {
				// no-op if the title can't have a talk page
			}

			$watchedItemStore->addWatchBatchForUser( $user, $pages );
		}

		return true;
	}
}
