<?php

/**
 * TAnalyticsDashboard class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Controls;

use belisoful\Analytics\Report\TAnalyticsFilter;
use belisoful\Analytics\TAnalyticsModule;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TInvalidDataValueException;
use Prado\TPropertyValue;
use Prado\Web\UI\WebControls\TWebControl;

/**
 * TAnalyticsDashboard class.
 *
 * TAnalyticsDashboard shows the reports of a {@see TAnalyticsModule} on a page. It renders one
 * element and loads `analytics-dashboard.js`, which reads the reports from the report service
 * of the module and draws them inside a shadow root: the totals of a range beside the range
 * before it, the visitors and page views over time, the breakdowns by page, source, technology
 * and place, the events, goals, funnels, retention, the web vitals and the visitors on the site
 * now.
 *
 * ```xml
 * <com:belisoful\Analytics\Controls\TAnalyticsDashboard Range="28d" />
 * ```
 *
 * The control renders nothing for a user who does not view the reports
 * ({@see TAnalyticsModule::canView()}). The report service answers such a user with `403` as
 * well, so hiding the control is a courtesy and the service is the guard.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsDashboard extends TWebControl
{
	/** The key the dashboard script is registered under. */
	public const SCRIPT_KEY = 'prado-analytics-dashboard';

	/**
	 * @return string the tag of the element, `div`
	 */
	protected function getTagName()
	{
		return 'div';
	}

	/**
	 * @return string the id of the analytics module; empty for the first {@see TAnalyticsModule} of the application
	 */
	public function getModuleID(): string
	{
		return $this->getViewState('ModuleID', '');
	}

	/**
	 * @param mixed $value the id of the analytics module
	 */
	public function setModuleID($value): void
	{
		$this->setViewState('ModuleID', TPropertyValue::ensureString($value), '');
	}

	/**
	 * @return string the range shown first, in a form {@see TAnalyticsFilter::fromRange()} reads; defaults to `28d`
	 */
	public function getRange(): string
	{
		return $this->getViewState('Range', TAnalyticsFilter::DEFAULT_RANGE);
	}

	/**
	 * @param mixed $value the range shown first
	 * @throws TInvalidDataValueException when the range does not read
	 */
	public function setRange($value): void
	{
		$value = TPropertyValue::ensureString($value);
		// Any day checks the form; the day the range ends on is the report's to say.
		TAnalyticsFilter::fromRange($value, TAnalyticsFilter::MAX_DAYS);
		$this->setViewState('Range', $value, TAnalyticsFilter::DEFAULT_RANGE);
	}

	/**
	 * @throws TConfigurationException when the application has no analytics module
	 * @return TAnalyticsModule the module whose reports are shown
	 */
	public function getModule(): TAnalyticsModule
	{
		$id = $this->getModuleID();
		$module = TAnalyticsModule::findModule($id);
		if ($module === null) {
			throw new TConfigurationException('analytics_module_required', $id);
		}
		return $module;
	}

	/**
	 * @return bool whether the current user views the reports
	 */
	public function getCanView(): bool
	{
		return $this->getModule()->canView();
	}

	/**
	 * Registers the dashboard script for a user who views the reports.
	 * @param mixed $param the event parameter
	 */
	public function onPreRender($param)
	{
		parent::onPreRender($param);
		if ($this->getCanView()) {
			$this->getModule()->registerScriptFile($this->getPage(), self::SCRIPT_KEY, 'analytics-dashboard.js');
		}
	}

	/**
	 * Adds the attributes the dashboard script reads.
	 * @param \Prado\Web\UI\THtmlWriter $writer the writer
	 */
	protected function addAttributesToRender($writer)
	{
		parent::addAttributesToRender($writer);
		$writer->addAttribute('data-prado-analytics-dashboard', '');
		$writer->addAttribute('data-url', $this->getModule()->getServiceUrl('report'));
		$writer->addAttribute('data-range', $this->getRange());
	}

	/**
	 * Renders the element for a user who views the reports, and nothing for any other.
	 * @param \Prado\Web\UI\THtmlWriter $writer the writer
	 */
	public function render($writer)
	{
		if ($this->getCanView()) {
			parent::render($writer);
		}
	}
}
