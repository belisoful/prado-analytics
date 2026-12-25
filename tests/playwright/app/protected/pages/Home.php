<?php

use Prado\Web\UI\TPage;

/**
 * The landing page: a postback that raises a server-side event.
 */
class Home extends TPage
{
	public function subscribe($sender, $param): void
	{
		$this->getApplication()->getModule('analytics')->trackEvent('newsletter_signup', 'home');
		$this->Subscribed->setText('Subscribed. Thank you.');
	}
}
