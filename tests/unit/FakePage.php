<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Web\UI\TControl;

/**
 * A LifecyclePage whose request kind a test sets: a postback or a callback, its target and its
 * parameter.
 */
class FakePage extends LifecyclePage
{
	public bool $postBack = false;

	public bool $callback = false;

	public ?TControl $target = null;

	public string $parameter = '';

	public function getIsPostBack()
	{
		return $this->postBack || $this->callback;
	}

	public function getIsCallback()
	{
		return $this->callback;
	}

	public function getPostBackEventTarget()
	{
		return $this->target;
	}

	public function getPostBackEventParameter()
	{
		return $this->parameter;
	}

	public function getCallbackEventTarget()
	{
		return $this->target;
	}
}
