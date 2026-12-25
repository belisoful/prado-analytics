<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\IO\TTextWriter;
use Prado\Web\UI\TForm;
use Prado\Web\UI\THtmlWriter;
use Prado\Web\UI\TPage;
use Prado\Web\UI\WebControls\THead;

/**
 * A TPage whose lifecycle a unit test drives step by step: the controls go in a form, and
 * runInit(), runLoad() and runPreRender() expose the protected recursive steps.
 */
class LifecyclePage extends TPage
{
	public TForm $form;

	/**
	 * @param array<\Prado\Web\UI\TControl> $controls the controls of the form
	 * @param bool $withHead whether the page has a THead
	 */
	public function __construct(array $controls = [], bool $withHead = false)
	{
		parent::__construct();
		if ($withHead) {
			$this->getControls()->add(new THead());
		}
		$this->form = new TForm();
		$this->form->setID('Form');
		$this->getControls()->add($this->form);
		foreach ($controls as $control) {
			$this->form->getControls()->add($control);
		}
	}

	public function runInit(): static
	{
		$this->initRecursive();
		return $this;
	}

	public function runLoad(): static
	{
		$this->loadRecursive();
		return $this;
	}

	public function runPreRender(): static
	{
		$this->preRenderRecursive();
		return $this;
	}

	/**
	 * Marks the page as rendering its form, so a control rendered on its own passes
	 * ensureRenderInForm().
	 */
	public function inForm(): static
	{
		$this->_inFormRender = true;
		return $this;
	}

	/**
	 * @param \Prado\Web\UI\TControl $control a control of the page
	 * @return string what the control renders
	 */
	public function renderOf($control): string
	{
		$writer = new THtmlWriter(new TTextWriter());
		$control->renderControl($writer);
		return $writer->flush();
	}
}
