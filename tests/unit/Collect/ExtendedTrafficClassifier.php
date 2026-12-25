<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TTrafficClassifier;

/**
 * A classifier that extends the tables, as the class docblock of TTrafficClassifier says a subclass does.
 */
class ExtendedTrafficClassifier extends TTrafficClassifier
{
	public const NOT_SET = '(unknown)';

	public const SEARCH_ENGINES = ['search.acme.test' => ['acme', 'find']] + parent::SEARCH_ENGINES;

	public const SOCIAL_NETWORKS = ['social.acme.test' => 'acmebook'] + parent::SOCIAL_NETWORKS;

	public const VIDEO_SITES = ['video.acme.test' => 'acmetube'] + parent::VIDEO_SITES;

	public const ASSISTANTS = ['ai.acme.test' => 'acmegpt'] + parent::ASSISTANTS;

	public const MAIL_CLIENTS = ['mail.acme.test' => 'acmemail'] + parent::MAIL_CLIENTS;

	public const CLICK_IDS = ['acmeclid' => ['acmebook', 'cpc']] + parent::CLICK_IDS;

	public const PAID_PATTERN = '/^(?:sponsored|.*cp[acmv].*|ppc|retargeting|paid.*)$/';
}
