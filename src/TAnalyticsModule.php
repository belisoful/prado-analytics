<?php

/**
 * TAnalyticsModule class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use belisoful\Analytics\Collect\TAnalyticsText;
use belisoful\Analytics\Collect\TTrafficClassifier;
use belisoful\Analytics\Collect\TUserAgent;
use belisoful\Analytics\Collect\TUserAgentParser;
use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Data\TAnalyticsStore;
use belisoful\Analytics\Report\TAnalyticsFilter;
use belisoful\Analytics\Report\TAnalyticsReport;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TInvalidDataValueException;
use Prado\Prado;
use Prado\Security\IUser;
use Prado\Security\Permissions\IPermissions;
use Prado\Security\Permissions\TPermissionEvent;
use Prado\Shell\TShellApplication;
use Prado\TPropertyValue;
use Prado\Util\Clock\TApplicationClockAwareTrait;
use Prado\Util\Cron\TCronTaskInfo;
use Prado\Util\Log\TLogger;
use Prado\Util\TDbModule;
use Prado\Web\Javascripts\TJavaScript;
use Prado\Web\Services\TPageService;
use Prado\Web\THttpCookie;
use Prado\Web\THttpCookieSameSite;
use Prado\Web\THttpRequest;
use Prado\Web\UI\TPage;

/**
 * TAnalyticsModule class.
 *
 * TAnalyticsModule records the traffic of an application in its own database and reports on it.
 * It records each page request on the server, and its script adds what only the browser knows.
 *
 * ```xml
 * <modules>
 *   <module id="db" class="Prado\Data\TDataSourceConfig">
 *     <database ConnectionString="mysql:host=localhost;dbname=site" Username="site" Password="secret" />
 *   </module>
 *   <module id="analytics" class="belisoful\Analytics\TAnalyticsModule" ConnectionID="db"
 *       HeatMaps="true" ViewRoles="Administrator" RetentionDays="400" />
 * </modules>
 * ```
 *
 * Without a `ConnectionID` the tables are in `analytics.db`, a sqlite file in the runtime path.
 *
 * **What is recorded.** A request of the page service becomes a hit of a session of a visitor:
 *
 * | Request | Hit kind | Property |
 * |---|---|---|
 * | `GET` of a page | page view | `TrackPageViews` |
 * | a postback | postback, with the control and parameter that raised it | `TrackPostBacks` |
 * | a callback of an active control | callback, with its control and parameter | `TrackCallbacks` |
 *
 * A session records the visitor, the landing and exit pages, the traffic source
 * ({@see TTrafficClassifier}), the browser, operating system and device ({@see TUserAgentParser}),
 * the language and the country. The script (`ClientTracking`) adds the screen and viewport, the
 * time zone, the engaged time, the scroll depth, the web vitals, outbound links, downloads, form
 * submissions, script errors and custom events. With `HeatMaps` it adds clicks, scroll reach
 * and, with `HeatMapKinds="click,scroll,move"`, pointer movement.
 *
 * **What is not recorded.** The first row that applies decides:
 *
 * | Request | Result |
 * |---|---|
 * | `Enabled="false"` | not recorded |
 * | a `HEAD` or `OPTIONS` request, or a prefetch | not recorded |
 * | an automated client, unless `TrackBots` | not recorded |
 * | `DNT: 1` or `Sec-GPC: 1`, with `HonorDoNotTrack` | not recorded |
 * | the opt-out cookie | not recorded |
 * | a path of `ExcludePaths`, an address of `ExcludeIps`, a user in a role of `ExcludeRoles` | not recorded |
 * | the consent module denies `ConsentCategory`, with `AnonymousWithoutConsent` | recorded with no cookie |
 * | the consent module denies `ConsentCategory` | not recorded |
 * | a behavior's `dyShouldTrack` returns false | not recorded |
 *
 * **Identity.** `IdentityMode="Cookie"` keeps a random visitor id in a first-party, HttpOnly
 * cookie. `IdentityMode="Cookieless"` derives the id from the day, the address and the user
 * agent, and stores nothing in the browser. The address is stored only as `IpMode` says, and
 * the user as `UserMode` says.
 *
 * **Reading.** {@see getReport()} returns the {@see TAnalyticsReport}. A user that
 * {@see canView()} admits also gets the report service ({@see TAnalyticsService}), the
 * {@see \belisoful\Analytics\Controls\TAnalyticsDashboard} and, on every page, the manager: a
 * movable pill that opens a menu and a tray with the page's numbers and its heat maps.
 *
 * **Events.** `trackEvent('sign_up', 'newsletter')` records an event of the current session
 * from PHP. In the browser, `PradoAnalytics.event('sign_up', {label: 'newsletter'})` does, and
 * so does an element with `data-analytics-event="sign_up"`.
 *
 * **Maintenance.** `RetentionDays` and the cron task `analytics->purge` delete old rows.
 * `prado-cli analytics/*` reports, purges and prints the schema.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 * @method bool dyShouldTrack(bool $track, THttpRequest $request) filters whether the request is recorded
 * @method string dyResolveCountry(string $country, THttpRequest $request) filters the country of the visitor
 * @method string dyResolvePath(string $path, THttpRequest $request) filters the path a hit is recorded under
 * @method bool dyViewAnalytics(bool $denied) returns true to deny the user the reports
 */
class TAnalyticsModule extends TDbModule implements IPermissions
{
	use TApplicationClockAwareTrait;

	/** The permission to view the reports and the manager. */
	public const PERM_ANALYTICS_VIEW = 'analytics_view';

	/** The id of the service the module registers. */
	public const SERVICE_ID = 'analytics';

	/** The key of the tracker script on a page. */
	public const SCRIPT_KEY = 'prado-analytics';

	/** The key of the manager script on a page. */
	public const MANAGER_KEY = 'prado-analytics-manager';

	/** The pattern of a visitor id and of a hit key. */
	public const KEY_PATTERN = '/^[a-f0-9]{32}$/D';

	/** The pattern of an event name. */
	public const EVENT_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.:\- ]{0,63}$/D';

	/** @var bool whether requests are recorded */
	private bool $_enabled = true;

	/** @var string the table prefix */
	private string $_tablePrefix = 'analytics_';

	/** @var bool whether the tables are created on first use */
	private bool $_autoCreateTables = true;

	/** @var string the id of the collector and report service */
	private string $_serviceID = self::SERVICE_ID;

	/** @var bool whether page views are recorded */
	private bool $_trackPageViews = true;

	/** @var bool whether postbacks are recorded */
	private bool $_trackPostBacks = true;

	/** @var bool whether callbacks are recorded */
	private bool $_trackCallbacks = false;

	/** @var bool whether the tracker script is added to pages */
	private bool $_clientTracking = true;

	/** @var bool whether heat-map cells are collected */
	private bool $_heatMaps = false;

	/** @var string[] the kinds of heat-map cell collected */
	private array $_heatMapKinds = ['click', 'scroll'];

	/** @var float the share of page views that collect heat-map cells */
	private float $_heatMapSampleRate = 1.0;

	/** @var string a TAnalyticsIdentityMode value */
	private string $_identityMode = TAnalyticsIdentityMode::Cookie;

	/** @var string the name of the visitor cookie */
	private string $_cookieName = '_pa';

	/** @var int the lifetime of the visitor cookie, in seconds */
	private int $_cookieLifetime = 34128000;

	/** @var int the seconds without activity after which a session ends */
	private int $_sessionTimeout = 1800;

	/** @var bool whether `DNT: 1` and `Sec-GPC: 1` stop recording */
	private bool $_honorDoNotTrack = true;

	/** @var string the id of the consent module */
	private string $_consentModule = '';

	/** @var string the consent category of analytics */
	private string $_consentCategory = 'analytics';

	/** @var string the consent category of heat maps; empty for that of analytics */
	private string $_heatMapConsentCategory = '';

	/** @var bool whether a request without consent is recorded with no cookie */
	private bool $_anonymousWithoutConsent = false;

	/** @var string a TAnalyticsIpMode value */
	private string $_ipMode = TAnalyticsIpMode::None;

	/** @var string a TAnalyticsUserMode value */
	private string $_userMode = TAnalyticsUserMode::Hash;

	/** @var bool whether automated clients are recorded */
	private bool $_trackBots = false;

	/** @var string[] path patterns that are not recorded */
	private array $_excludePaths = [];

	/** @var string[] address patterns that are not recorded */
	private array $_excludeIps = [];

	/** @var string[] roles whose users are not recorded */
	private array $_excludeRoles = [];

	/** @var string[] query parameters that are part of the path of a hit */
	private array $_queryParameters = [];

	/** @var string[] query parameters that hold a site search phrase */
	private array $_searchParameters = ['q', 's', 'search', 'query'];

	/** @var string[] further hosts of the site */
	private array $_internalHosts = [];

	/** @var string the request header that holds the country of the visitor */
	private string $_countryHeader = '';

	/** @var string the request header that holds the address of the visitor */
	private string $_clientIpHeader = '';

	/** @var string the time zone days and hours are counted in */
	private string $_timeZone = '';

	/** @var int the days rows are kept; 0 keeps them */
	private int $_retentionDays = 0;

	/** @var string[] roles whose users view the reports */
	private array $_viewRoles = ['Administrator'];

	/** @var string[] names of users who view the reports */
	private array $_viewUsers = [];

	/** @var bool whether the manager is added to the pages of a user who views the reports */
	private bool $_showManager = true;

	/** @var string the URL of the page that holds the dashboard */
	private string $_dashboardUrl = '';

	/** @var array<string, string> goal name => what completes it */
	private array $_goals = [];

	/** @var array<string, string[]> funnel name => its steps */
	private array $_funnels = [];

	/** @var ?TAnalyticsStore the store */
	private ?TAnalyticsStore $_store = null;

	/** @var ?TAnalyticsReport the report */
	private ?TAnalyticsReport $_report = null;

	/** @var ?array<string, mixed> the hit of the current request, until it is written */
	private ?array $_hit = null;

	/** @var ?array{id: int, session: int, visitor: string, path: string, key: string} the written hit of the current request */
	private ?array $_written = null;

	/** @var array<int, array<string, mixed>> events raised before the hit is written */
	private array $_events = [];

	/** @var ?TPage the page of the current request */
	private ?TPage $_page = null;

	/** @var float the time the module was initialized */
	private float $_startTime = 0.0;

	/** @var bool whether the page service is hooked */
	private bool $_hooked = false;

	/**
	 * Initializes the module: registers the service and attaches the request handlers.
	 * @param mixed $config the module configuration
	 * @throws TConfigurationException when the table prefix is not valid
	 */
	public function init($config)
	{
		parent::init($config);
		TAnalyticsSchema::assertPrefix($this->getTablePrefix());
		$this->_startTime = $this->getClock()->microtime();
		$app = $this->getApplication();
		$this->registerService();
		$app->attachEventHandler('onInitComplete', [$this, 'attachPageServiceHandler']);
		$app->attachEventHandler('onAuthenticationComplete', [$this, 'beginHit']);
		$app->attachEventHandler('onPreFlushOutput', [$this, 'recordHit']);
		$app->attachEventHandler('onEndRequest', [$this, 'recordHit']);
		$this->registerShellAction();
	}

	/**
	 * Registers the collector and report service under {@see getServiceID()}, unless one is configured.
	 */
	protected function registerService(): void
	{
		$app = $this->getApplication();
		$id = $this->getServiceID();
		$entry = $app->getRegisteredService($id);
		if ($entry === null) {
			$app->registerService($id, TAnalyticsService::class, ['ModuleID' => (string) $this->getID()]);
		} elseif (!\is_a($entry[0], TAnalyticsService::class, true)) {
			Prado::log('Service "' . $id . '" is ' . $entry[0] . ', which is no TAnalyticsService; the browser cannot report to it.', TLogger::WARNING, static::class);
		}
	}

	/**
	 * Registers the shell action when the application is a shell application.
	 * @return bool whether the action was registered
	 */
	public function registerShellAction(): bool
	{
		$app = $this->getApplication();
		if (!($app instanceof TShellApplication) || $app->hasShellActionClass(TAnalyticsShellAction::class)) {
			return false;
		}
		$app->addShellActionClass(['class' => TAnalyticsShellAction::class, 'Module' => $this]);
		return true;
	}

	/**
	 * Attaches to the page service, so the scripts are registered on the page it runs.
	 * @param mixed $sender the application
	 * @param mixed $param the event parameter
	 */
	public function attachPageServiceHandler($sender, $param): void
	{
		$service = $this->getApplication()->getService();
		if ($this->_hooked || !($service instanceof TPageService)) {
			return;
		}
		$this->_hooked = true;
		$service->attachEventHandler('onPreRunPage', [$this, 'preRunPage']);
	}

	/**
	 * Remembers the page and attaches the script registration to it.
	 * @param mixed $sender the page service
	 * @param mixed $page the page that runs
	 */
	public function preRunPage($sender, $page): void
	{
		if ($page instanceof TPage) {
			$this->_page = $page;
			$page->attachEventHandler('onPreRenderComplete', [$this, 'registerPageScripts']);
		}
	}

	/**
	 * Starts the hit of the request once the user is known.
	 *
	 * The hit is held in memory and written by {@see recordHit()}. The visitor cookie is set
	 * here, before any output.
	 * @param mixed $sender the application
	 * @param mixed $param the event parameter
	 */
	public function beginHit($sender, $param): void
	{
		try {
			$app = $this->getApplication();
			$service = $app->getService();
			if (!$this->getEnabled() || !($service instanceof TPageService)) {
				return;
			}
			$request = $app->getRequest();
			$agent = $this->parseUserAgent($request);
			$consent = $this->resolveConsent();
			if (!$this->shouldTrack($request, $agent, $consent)) {
				return;
			}
			$cookie = $consent === true && $this->getIdentityMode() === TAnalyticsIdentityMode::Cookie;
			$path = $this->resolvePath($request);
			$this->_hit = [
				'key' => $this->createKey(),
				'visitor' => $this->resolveVisitor($request, $cookie),
				'agent' => $agent,
				'path' => $path,
				'page' => TAnalyticsText::clean($service->getRequestedPagePath(), 128),
				'method' => TAnalyticsText::clean($request->getRequestType(), 8),
				'heat' => $this->getHeatMaps() && $this->isGranted($this->getHeatMapCategory()),
			];
		} catch (\Throwable $e) {
			$this->_hit = null;
			Prado::log('The hit could not be started: ' . $e->getMessage(), TLogger::ERROR, static::class);
		}
	}

	/**
	 * Writes the hit of the request: its session, the hit and the events raised so far.
	 *
	 * Runs before the output is flushed, so the hit exists when the browser reports to it, and
	 * again at the end of the request for a request that ends in an error.
	 * @param mixed $sender the application
	 * @param mixed $param the event parameter
	 */
	public function recordHit($sender = null, $param = null): void
	{
		$hit = $this->_hit;
		if ($hit === null) {
			return;
		}
		$this->_hit = null;
		try {
			$kind = $this->resolveKind();
			if ($kind === null) {
				return;
			}
			$store = $this->getStore();
			$this->_written = $store->transaction(fn (): array => $this->writeHit($hit, $kind));
			$events = $this->_events;
			$this->_events = [];
			foreach ($events as $event) {
				$this->writeEvent($event);
			}
		} catch (\Throwable $e) {
			Prado::log('The hit could not be recorded: ' . $e->getMessage(), TLogger::ERROR, static::class);
		}
	}

	/**
	 * @return ?int the kind of the hit of this request, a {@see TAnalyticsHitKind} value; null when its kind is not recorded
	 */
	protected function resolveKind(): ?int
	{
		$page = $this->_page;
		if ($page !== null && $page->getIsCallback()) {
			return $this->getTrackCallbacks() ? TAnalyticsHitKind::Callback : null;
		}
		if ($page !== null && $page->getIsPostBack()) {
			return $this->getTrackPostBacks() ? TAnalyticsHitKind::PostBack : null;
		}
		return $this->getTrackPageViews() ? TAnalyticsHitKind::PageView : null;
	}

	/**
	 * Writes the session and the hit of the request.
	 * @param array<string, mixed> $hit the hit {@see beginHit()} started
	 * @param int $kind the kind of hit, a {@see TAnalyticsHitKind} value
	 * @return array{id: int, session: int, visitor: string, path: string, key: string} the written hit
	 */
	protected function writeHit(array $hit, int $kind): array
	{
		$app = $this->getApplication();
		$request = $app->getRequest();
		$store = $this->getStore();
		$now = $this->getClock()->time();
		$pageView = $kind === TAnalyticsHitKind::PageView;
		$visitor = (string) $hit['visitor'];
		$path = (string) $hit['path'];
		$userId = $this->resolveUserId($app->getUser());
		$session = $store->findOpenSession($visitor, $now - $this->getSessionTimeout());
		// Another user on the same browser starts a session of their own, so erasing one user's sessions leaves the other's whole.
		if ($session !== null && $userId !== null && (string) $session['user_id'] !== '' && (string) $session['user_id'] !== $userId) {
			$session = null;
		}
		if ($session === null) {
			$sessionId = $store->insert(TAnalyticsSchema::SESSION, $this->createSessionRow($request, $hit, $now, $userId, $pageView));
			$previous = '';
		} else {
			$sessionId = (int) $session['id'];
			$previous = (string) $session['exit_path'];
			$set = ['last_at' => $now];
			if ($pageView) {
				$set['exit_path'] = $path;
			}
			if ($userId !== null) {
				$set['user_id'] = $userId;
			}
			$store->update(TAnalyticsSchema::SESSION, $sessionId, $set, ['hits' => 1, 'pageviews' => $pageView ? 1 : 0]);
		}
		$page = $this->_page;
		$target = '';
		$parameter = '';
		$title = '';
		if ($page !== null) {
			if ($kind === TAnalyticsHitKind::Callback) {
				$control = $page->getCallbackEventTarget();
				$parameter = TAnalyticsText::clean($page->getRequest()->itemAt(TPage::FIELD_CALLBACK_PARAMETER), 128);
			} else {
				$control = $kind === TAnalyticsHitKind::PostBack ? $page->getPostBackEventTarget() : null;
				$parameter = $kind === TAnalyticsHitKind::PostBack ? TAnalyticsText::clean($page->getPostBackEventParameter(), 128) : '';
			}
			$target = $control !== null ? TAnalyticsText::clean($control->getUniqueID(), 128) : '';
			$title = TAnalyticsText::clean($page->getTitle());
		}
		$id = $store->insert(TAnalyticsSchema::HIT, [
			'hit_key' => (string) $hit['key'],
			'session_id' => $sessionId,
			'visitor' => $visitor,
			'at' => $now,
			'day' => $this->dayOf($now),
			'hour' => $this->hourOf($now),
			'kind' => $kind,
			'path' => $path,
			'page' => (string) $hit['page'],
			'title' => $title,
			'prev_path' => $pageView ? $previous : '',
			'method' => (string) $hit['method'],
			'status' => (int) $app->getResponse()->getStatusCode(),
			'duration_ms' => (int) \max(0, \round(($this->getClock()->microtime() - $this->_startTime) * 1000)),
			'target' => $target,
			'parameter' => $parameter,
		]);
		if ($pageView) {
			foreach ($this->getSearchParameters() as $name) {
				$phrase = TAnalyticsText::clean($request->getQueryParameters()[$name] ?? null);
				if ($phrase !== '') {
					$this->_events[] = ['name' => 'search', 'category' => 'site', 'label' => $phrase, 'value' => null, 'params' => []];
					break;
				}
			}
		}
		return ['id' => $id, 'session' => $sessionId, 'visitor' => $visitor, 'path' => $path, 'key' => (string) $hit['key']];
	}

	/**
	 * @param THttpRequest $request the request
	 * @param array<string, mixed> $hit the hit {@see beginHit()} started
	 * @param int $now the current time
	 * @param ?string $userId the user as sessions record it
	 * @param bool $pageView whether the first hit of the session is a page view
	 * @return array<string, null|float|int|string> the row of a new session
	 */
	protected function createSessionRow(THttpRequest $request, array $hit, int $now, ?string $userId, bool $pageView): array
	{
		/** @var TUserAgent $agent */
		$agent = $hit['agent'];
		$host = TAnalyticsText::clean(\strtolower((string) ($request->getHeader('Host') ?? $request->getServerName())), 128);
		$source = $this->createTrafficClassifier()->classify(
			$request->getQueryParameters(),
			(string) $request->getUrlReferrer(),
			\array_merge([$host], $this->getInternalHosts())
		);
		$languages = $request->getUserLanguages();
		$address = $this->resolveAddress($request);
		return [
			'visitor' => (string) $hit['visitor'],
			'user_id' => $userId,
			'started_at' => $now,
			'last_at' => $now,
			'day' => $this->dayOf($now),
			'hour' => $this->hourOf($now),
			'is_new' => $this->getStore()->isKnownVisitor((string) $hit['visitor']) ? 0 : 1,
			'pageviews' => $pageView ? 1 : 0,
			'hits' => 1,
			'entry_path' => (string) $hit['path'],
			'exit_path' => (string) $hit['path'],
			'host' => $host,
			'referrer_host' => $source->getReferrerHost(),
			'referrer_path' => $source->getReferrerPath(),
			'source' => $source->getSource(),
			'medium' => $source->getMedium(),
			'campaign' => $source->getCampaign(),
			'term' => $source->getTerm(),
			'content' => $source->getContent(),
			'channel' => $source->getChannel(),
			'device' => $agent->getDevice(),
			'browser' => $agent->getIsBot() ? $agent->getBot() : $agent->getBrowser(),
			'browser_version' => $agent->getBrowserVersion(),
			'os' => $agent->getOs(),
			'os_version' => $agent->getOsVersion(),
			'language' => TAnalyticsText::clean((string) ($languages[0] ?? ''), 16),
			'country' => $this->resolveCountry($request),
			'ip' => $this->maskAddress($address),
			'screen' => '',
			'viewport' => '',
			'timezone' => '',
		];
	}

	/**
	 * Records an event of the session of the current request.
	 * @param string $name the event name: a letter or digit, then letters, digits, spaces and `_ . : -`, 64 characters at most
	 * @param string $label what the event is about
	 * @param ?float $value a number of the event, such as an amount
	 * @param array<string, mixed> $params further values, stored as JSON
	 * @param string $category a group of events
	 * @throws TInvalidDataValueException when the name is not valid
	 * @return bool whether the event is recorded; false when the request is not recorded
	 */
	public function trackEvent(string $name, string $label = '', ?float $value = null, array $params = [], string $category = ''): bool
	{
		if (\preg_match(self::EVENT_PATTERN, $name) !== 1) {
			throw new TInvalidDataValueException('analytics_event_invalid', $name);
		}
		$event = [
			'name' => $name,
			'category' => TAnalyticsText::clean($category, 64),
			'label' => TAnalyticsText::clean($label),
			'value' => $value !== null && \is_finite($value) ? $value : null,
			'params' => $params,
		];
		if ($this->_written !== null) {
			try {
				$this->writeEvent($event);
			} catch (\Throwable $e) {
				Prado::log('The event could not be recorded: ' . $e->getMessage(), TLogger::ERROR, static::class);
				return false;
			}
			return true;
		}
		if (!$this->getIsTracking()) {
			return false;
		}
		$this->_events[] = $event;
		return true;
	}

	/**
	 * Writes an event of the written hit.
	 * @param array<string, mixed> $event `name`, `category`, `label`, `value` and `params`
	 */
	protected function writeEvent(array $event): void
	{
		$written = $this->_written;
		if ($written === null) {
			return;
		}
		$this->getStore()->transaction(function () use ($event, $written): void {
			$this->insertEvent($written['session'], $written['id'], $written['visitor'], $written['path'], $event);
		});
	}

	/**
	 * Inserts an event and counts it on its session.
	 * @param int $sessionId the session of the event
	 * @param ?int $hitId the hit of the event
	 * @param string $visitor the visitor id
	 * @param string $path the page of the event
	 * @param array<string, mixed> $event `name`, `category`, `label`, `value` and `params`
	 * @return int the id of the event
	 */
	public function insertEvent(int $sessionId, ?int $hitId, string $visitor, string $path, array $event): int
	{
		$now = $this->getClock()->time();
		$params = $event['params'] ?? [];
		$json = \is_array($params) && $params !== [] ? \json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;
		$store = $this->getStore();
		$id = $store->insert(TAnalyticsSchema::EVENT, [
			'session_id' => $sessionId,
			'hit_id' => $hitId,
			'visitor' => $visitor,
			'at' => $now,
			'day' => $this->dayOf($now),
			'hour' => $this->hourOf($now),
			'name' => (string) $event['name'],
			'category' => (string) ($event['category'] ?? ''),
			'label' => (string) ($event['label'] ?? ''),
			'value' => $event['value'] ?? null,
			'path' => $path,
			'params' => \is_string($json) && \strlen($json) <= 4096 ? $json : null,
		]);
		$store->update(TAnalyticsSchema::SESSION, $sessionId, ['last_at' => $now], ['events' => 1]);
		return $id;
	}

	/**
	 * Decides whether a request is recorded.
	 * @param THttpRequest $request the request
	 * @param TUserAgent $agent the client
	 * @param ?bool $consent true with consent, null for recording with no cookie, false without
	 * @return bool whether the request is recorded, per the table of the class docblock
	 */
	protected function shouldTrack(THttpRequest $request, TUserAgent $agent, ?bool $consent): bool
	{
		$method = \strtoupper((string) $request->getRequestType());
		if ($method === 'HEAD' || $method === 'OPTIONS' || $this->isPrefetch($request)) {
			return false;
		}
		if ($agent->getIsBot() && !$this->getTrackBots()) {
			return false;
		}
		if ($this->getHonorDoNotTrack() && $this->hasDoNotTrack($request)) {
			return false;
		}
		if ($this->getIsOptedOut()) {
			return false;
		}
		$path = (string) \parse_url((string) $request->getRequestUri(), PHP_URL_PATH);
		$excluded = $this->getExcludePaths();
		if ($excluded !== [] && ($this->matchesAny($excluded, $path) || $this->matchesAny($excluded, $this->resolvePath($request)))) {
			return false;
		}
		if ($this->matchesAny($this->getExcludeIps(), $this->resolveAddress($request))) {
			return false;
		}
		$user = $this->getApplication()->getUser();
		if ($user !== null) {
			foreach ($this->getExcludeRoles() as $role) {
				if ($user->isInRole($role)) {
					return false;
				}
			}
		}
		if ($consent === false) {
			return false;
		}
		return $this->dyShouldTrack(true, $request) !== false;
	}

	/**
	 * @param THttpRequest $request the request
	 * @return bool whether the browser fetches the page ahead of a navigation
	 */
	protected function isPrefetch(THttpRequest $request): bool
	{
		foreach (['Sec-Purpose', 'Purpose', 'X-Moz', 'X-Purpose'] as $header) {
			$value = \strtolower((string) $request->getHeader($header));
			if (\str_contains($value, 'prefetch') || \str_contains($value, 'prerender') || $value === 'preview') {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param THttpRequest $request the request
	 * @return bool whether the request carries `DNT: 1` or `Sec-GPC: 1`
	 */
	protected function hasDoNotTrack(THttpRequest $request): bool
	{
		return \trim((string) $request->getHeader('DNT')) === '1' || \trim((string) $request->getHeader('Sec-GPC')) === '1';
	}

	/**
	 * @return bool whether the request carries the opt-out cookie
	 */
	public function getIsOptedOut(): bool
	{
		$cookie = $this->getApplication()->getRequest()->getCookies()->findCookieByName($this->getOptOutCookieName());
		return $cookie !== null && $cookie->getValue() === '1';
	}

	/**
	 * Sets or removes the opt-out cookie of the browser.
	 * @param bool $optOut whether the browser is no longer recorded
	 */
	public function setOptedOut(bool $optOut): void
	{
		$app = $this->getApplication();
		$cookie = new THttpCookie($this->getOptOutCookieName(), $optOut ? '1' : '');
		$cookie->setHttpOnly(true);
		$cookie->setSameSite(THttpCookieSameSite::Lax);
		$cookie->setSecure((bool) $app->getRequest()->getIsSecureConnection());
		$cookie->setPath('/');
		if ($optOut) {
			$cookie->setExpire($this->getClock()->time() + $this->getCookieLifetime());
			$app->getResponse()->addCookie($cookie);
		} else {
			$app->getResponse()->removeCookie($cookie);
		}
	}

	/**
	 * @return string the name of the opt-out cookie
	 */
	public function getOptOutCookieName(): string
	{
		return $this->getCookieName() . '_optout';
	}

	/**
	 * Reads the consent of the visitor for analytics.
	 * @return ?bool true with consent or without a consent module; null when the request is recorded with no cookie; false when it is not recorded
	 */
	protected function resolveConsent(): ?bool
	{
		if ($this->isGranted($this->getConsentCategory())) {
			return true;
		}
		return $this->getAnonymousWithoutConsent() ? null : false;
	}

	/**
	 * @param string $category a consent category
	 * @return bool whether the consent module grants the category; true without a consent module
	 */
	protected function isGranted(string $category): bool
	{
		$id = $this->getConsentModule();
		if ($id === '') {
			return true;
		}
		$module = $this->getApplication()->getModule($id);
		if ($module === null || !\method_exists($module, 'isGranted')) {
			Prado::log('ConsentModule "' . $id . '" has no isGranted(); consent counts as not given.', TLogger::WARNING, static::class);
			return false;
		}
		return $module->isGranted($category) === true;
	}

	/**
	 * @return string the consent category of heat maps
	 */
	protected function getHeatMapCategory(): string
	{
		$category = $this->getHeatMapConsentCategory();
		return $category !== '' ? $category : $this->getConsentCategory();
	}

	/**
	 * Returns the visitor id of the request.
	 * @param THttpRequest $request the request
	 * @param bool $cookie whether the id is kept in the visitor cookie
	 * @return string the id: that of the cookie, a new one that is set as the cookie, or the cookieless one
	 */
	protected function resolveVisitor(THttpRequest $request, bool $cookie): string
	{
		if (!$cookie) {
			return $this->createCookielessId($request);
		}
		$existing = $request->getCookies()->findCookieByName($this->getCookieName());
		if ($existing !== null && \preg_match(self::KEY_PATTERN, (string) $existing->getValue()) === 1) {
			return (string) $existing->getValue();
		}
		$id = $this->createKey();
		$new = new THttpCookie($this->getCookieName(), $id);
		$new->setHttpOnly(true);
		$new->setSameSite(THttpCookieSameSite::Lax);
		$new->setSecure((bool) $request->getIsSecureConnection());
		$new->setPath('/');
		$new->setExpire($this->getClock()->time() + $this->getCookieLifetime());
		$this->getApplication()->getResponse()->addCookie($new);
		return $id;
	}

	/**
	 * @param THttpRequest $request the request
	 * @return string an id that is the same for one address and user agent on one day of one host, and that names neither
	 */
	protected function createCookielessId(THttpRequest $request): string
	{
		$data = $this->dayOf($this->getClock()->time()) . "\n" . $request->getServerName() . "\n"
			. $this->resolveAddress($request) . "\n" . $request->getUserAgent();
		return \substr($this->hash($data, 'visitor'), 0, 32);
	}

	/**
	 * @return string 32 random hexadecimal digits
	 */
	public function createKey(): string
	{
		return \bin2hex(\random_bytes(16));
	}

	/**
	 * @param string $data the data
	 * @param string $purpose what the digest is for, so one value gives different digests for different uses
	 * @return string the HMAC-SHA256 of the data under the application's validation key, in hexadecimal
	 */
	protected function hash(string $data, string $purpose): string
	{
		$key = (string) $this->getApplication()->getSecurityManager()->getValidationKey();
		return \hash_hmac('sha256', $purpose . "\n" . $data, $key);
	}

	/**
	 * @param ?IUser $user the user of the request
	 * @return ?string the user as `UserMode` records it; null for a guest or with `UserMode="None"`
	 */
	public function resolveUserId(?IUser $user): ?string
	{
		$mode = $this->getUserMode();
		if ($user === null || $user->getIsGuest() || $mode === TAnalyticsUserMode::None) {
			return null;
		}
		$name = (string) $user->getName();
		return $mode === TAnalyticsUserMode::Name ? TAnalyticsText::clean($name, 64) : \substr($this->hash(\strtolower($name), 'user'), 0, 64);
	}

	/**
	 * @param THttpRequest $request the request
	 * @return TUserAgent the client, read from the user agent and the client hints
	 */
	protected function parseUserAgent(THttpRequest $request): TUserAgent
	{
		return $this->createUserAgentParser()->parse((string) $request->getUserAgent(), [
			'sec-ch-ua' => $request->getHeader('Sec-CH-UA'),
			'sec-ch-ua-mobile' => $request->getHeader('Sec-CH-UA-Mobile'),
			'sec-ch-ua-platform' => $request->getHeader('Sec-CH-UA-Platform'),
			'sec-ch-ua-platform-version' => $request->getHeader('Sec-CH-UA-Platform-Version'),
		]);
	}

	/**
	 * @return TUserAgentParser the parser of user agents; a subclass returns its own
	 */
	protected function createUserAgentParser(): TUserAgentParser
	{
		return new TUserAgentParser();
	}

	/**
	 * @return TTrafficClassifier the classifier of traffic sources; a subclass returns its own
	 */
	protected function createTrafficClassifier(): TTrafficClassifier
	{
		return new TTrafficClassifier();
	}

	/**
	 * Returns the path a hit of the request is recorded under.
	 *
	 * The path is that of the URL. A service parameter in the query string, as in
	 * `index.php?page=Home`, is kept with it, and so are the parameters of `QueryParameters`.
	 * @param THttpRequest $request the request
	 * @return string the path, 255 bytes at most
	 */
	public function resolvePath(THttpRequest $request): string
	{
		$path = (string) \parse_url((string) $request->getRequestUri(), PHP_URL_PATH);
		if ($path === '') {
			$path = '/';
		}
		$query = $request->getQueryParameters();
		$kept = [];
		$serviceID = (string) $request->getServiceID();
		if ($serviceID !== '' && isset($query[$serviceID]) && \is_string($query[$serviceID])) {
			$kept[$serviceID] = $query[$serviceID];
		}
		foreach ($this->getQueryParameters() as $name) {
			if (isset($query[$name]) && \is_string($query[$name]) && $query[$name] !== '') {
				$kept[$name] = $query[$name];
			}
		}
		if ($kept !== []) {
			$path .= '?' . \http_build_query($kept, '', '&', PHP_QUERY_RFC3986);
		}
		return TAnalyticsText::clean((string) $this->dyResolvePath($path, $request));
	}

	/**
	 * @param THttpRequest $request the request
	 * @return string the address of the visitor: that of `ClientIpHeader` when it holds one, else that of the connection; empty when neither is an address
	 */
	public function resolveAddress(THttpRequest $request): string
	{
		$header = $this->getClientIpHeader();
		if ($header !== '') {
			$first = \trim(\explode(',', (string) $request->getHeader($header))[0]);
			if (\filter_var($first, FILTER_VALIDATE_IP) !== false) {
				return $first;
			}
		}
		$address = (string) $request->getUserHostAddress();
		return \filter_var($address, FILTER_VALIDATE_IP) !== false ? $address : '';
	}

	/**
	 * @param string $address an address
	 * @return ?string the address as `IpMode` stores it; null when nothing is stored, which is so for text that is no address
	 */
	public function maskAddress(string $address): ?string
	{
		$mode = $this->getIpMode();
		if ($mode === TAnalyticsIpMode::None || \filter_var($address, FILTER_VALIDATE_IP) === false) {
			return null;
		}
		if ($mode === TAnalyticsIpMode::Full) {
			return $address;
		}
		$packed = (string) \inet_pton($address);
		$keep = \strlen($packed) === 4 ? 3 : 6;
		return (string) \inet_ntop(\substr($packed, 0, $keep) . \str_repeat("\0", \strlen($packed) - $keep));
	}

	/**
	 * @param THttpRequest $request the request
	 * @return string the country of the visitor as two uppercase letters; empty when unknown
	 */
	protected function resolveCountry(THttpRequest $request): string
	{
		$country = '';
		$header = $this->getCountryHeader();
		if ($header !== '') {
			$country = (string) $request->getHeader($header);
		}
		$id = $this->getConsentModule();
		if ($country === '' && $id !== '') {
			$module = $this->getApplication()->getModule($id);
			if ($module !== null && \method_exists($module, 'getRegion')) {
				$country = \substr((string) $module->getRegion(), 0, 2);
			}
		}
		$country = \strtoupper(\trim((string) $this->dyResolveCountry($country, $request)));
		return \preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : '';
	}

	/**
	 * @param string[] $patterns patterns in which `*` stands for any text
	 * @param string $subject the text
	 * @return bool whether a pattern matches the whole text
	 */
	protected function matchesAny(array $patterns, string $subject): bool
	{
		foreach ($patterns as $pattern) {
			$regex = '/^' . \str_replace('\*', '.*', \preg_quote($pattern, '/')) . '$/s';
			if (\preg_match($regex, $subject) === 1) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Registers the tracker script, and the manager for a user who views the reports.
	 * @param mixed $sender the page
	 * @param mixed $param the event parameter
	 */
	public function registerPageScripts($sender, $param): void
	{
		try {
			$page = $this->_page;
			if ($page === null || $page->getIsCallback()) {
				return;
			}
			if ($this->_hit !== null && $this->getClientTracking() && $this->resolveKind() !== null) {
				$this->registerScript($page, self::SCRIPT_KEY, 'analytics.js', 'PradoAnalyticsConfig', $this->getTrackerConfig());
			}
			if ($this->getShowManager() && $this->canView()) {
				$this->registerScript($page, self::MANAGER_KEY, 'analytics-manager.js', 'PradoAnalyticsManagerConfig', $this->getManagerConfig());
			}
		} catch (\Throwable $e) {
			Prado::log('The analytics scripts could not be registered: ' . $e->getMessage(), TLogger::ERROR, static::class);
		}
	}

	/**
	 * Registers a script file of the package and its configuration on a page.
	 * @param TPage $page the page
	 * @param string $key the key of the script
	 * @param string $file the file under `assets`
	 * @param string $global the global variable the configuration is assigned to
	 * @param array<string, mixed> $config the configuration
	 */
	public function registerScript(TPage $page, string $key, string $file, string $global, array $config): void
	{
		$script = 'window.' . $global . ' = ' . TJavaScript::jsonEncode($config) . ';';
		if ($page->getHead() !== null) {
			$page->getClientScript()->registerHeadScript($key, $script);
		} else {
			$page->getClientScript()->registerBeginScript($key, $script);
		}
		$this->registerScriptFile($page, $key, $file);
	}

	/**
	 * Registers a script file of the package on a page.
	 *
	 * The file loads asynchronously from the head when the page has a {@see \Prado\Web\UI\WebControls\THead}.
	 * @param TPage $page the page
	 * @param string $key the key of the script
	 * @param string $file the file under `assets`
	 */
	public function registerScriptFile(TPage $page, string $key, string $file): void
	{
		$url = $this->publishAsset('Controls' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $file, self::class);
		if ($page->getHead() !== null) {
			$page->getClientScript()->registerHeadScriptFile($key, $url, true);
		} else {
			$page->getClientScript()->registerScriptFile($key, $url);
		}
	}

	/**
	 * Finds an analytics module of the application.
	 * @param string $id the id of the module; empty for the first {@see TAnalyticsModule} of the application
	 * @return ?static the module; null when the application has none
	 */
	public static function findModule(string $id = ''): ?static
	{
		$app = Prado::getApplication();
		$module = $id !== '' ? $app->getModule($id) : null;
		if (!($module instanceof static)) {
			$modules = $app->getModulesByType(static::class);
			$module = \reset($modules);
			if (\is_string(\key($modules)) && !($module instanceof static)) {
				$module = $app->getModule(\key($modules));
			}
		}
		return $module instanceof static ? $module : null;
	}

	/**
	 * @return array<string, mixed> the configuration of the tracker script for the current hit
	 */
	public function getTrackerConfig(): array
	{
		$hit = $this->_hit ?? $this->_written ?? [];
		$heat = ($hit['heat'] ?? false) === true && $this->sample($this->getHeatMapSampleRate());
		return [
			'url' => $this->getServiceUrl('collect'),
			'key' => (string) ($hit['key'] ?? ''),
			'path' => (string) ($hit['path'] ?? ''),
			'heat' => $heat ? $this->getHeatMapKinds() : [],
		];
	}

	/**
	 * @return array<string, mixed> the configuration of the manager script for the current page
	 */
	public function getManagerConfig(): array
	{
		$hit = $this->_hit ?? $this->_written ?? [];
		$request = $this->getApplication()->getRequest();
		return [
			'url' => $this->getServiceUrl('report'),
			'optOutUrl' => $this->getServiceUrl('optout'),
			'path' => (string) ($hit['path'] ?? $this->resolvePath($request)),
			'dashboard' => $this->getDashboardUrl(),
			'tracking' => $this->getIsTracking(),
			'optedOut' => $this->getIsOptedOut(),
			'heatMaps' => $this->getHeatMaps(),
			'token' => $request->getCsrfToken(),
		];
	}

	/**
	 * @param float $rate a share, 0 to 1
	 * @return bool true for that share of calls
	 */
	protected function sample(float $rate): bool
	{
		return $rate >= 1.0 || ($rate > 0.0 && \random_int(0, 999999) < $rate * 1000000);
	}

	/**
	 * @param string $parameter the service parameter: `collect`, `report` or `optout`
	 * @return string the URL of the service
	 */
	public function getServiceUrl(string $parameter): string
	{
		return (string) $this->getApplication()->getRequest()->constructUrl($this->getServiceID(), $parameter, null, false);
	}

	/**
	 * Decides whether a user views the reports and the manager.
	 *
	 * | User | Result |
	 * |---|---|
	 * | any, with `*` in `ViewUsers` | views |
	 * | a guest | does not view |
	 * | one a behavior's `dyViewAnalytics` denies, as the permissions manager does for {@see PERM_ANALYTICS_VIEW} | does not view |
	 * | one named in `ViewUsers` or in a role of `ViewRoles` | views |
	 * @param ?IUser $user the user; null for the user of the request
	 * @return bool whether the user views the reports
	 */
	public function canView(?IUser $user = null): bool
	{
		if (\in_array('*', $this->getViewUsers(), true)) {
			return true;
		}
		$user ??= $this->getApplication()->getUser();
		if ($user === null || $user->getIsGuest()) {
			return false;
		}
		if ($this->dyViewAnalytics(false) === true) {
			return false;
		}
		if (\in_array(\strtolower((string) $user->getName()), \array_map('strtolower', $this->getViewUsers()), true)) {
			return true;
		}
		foreach ($this->getViewRoles() as $role) {
			if ($user->isInRole($role)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param \Prado\Security\Permissions\TPermissionsManager $manager the permissions manager
	 * @return TPermissionEvent[] the permission that can deny a user the reports
	 */
	public function getPermissions($manager)
	{
		return [
			new TPermissionEvent(static::PERM_ANALYTICS_VIEW, 'View the analytics reports and the on-page manager.', 'dyViewAnalytics'),
		];
	}

	/**
	 * Deletes the rows older than `RetentionDays`. The cron task `analytics->purge` runs it.
	 * @param ?int $days the days rows are kept; null for `RetentionDays`
	 * @return int the number of rows deleted; 0 when rows are kept
	 */
	public function purge(?int $days = null): int
	{
		$days ??= $this->getRetentionDays();
		if ($days <= 0) {
			return 0;
		}
		$before = $this->getClock()->time() - $days * 86400;
		return $this->getStore()->purge($before, $this->dayOf($before));
	}

	/**
	 * Deletes every session of a user, with its hits and events.
	 * @param string $userName the name of the user
	 * @return int the number of rows deleted; 0 with `UserMode="None"`, which records no user
	 */
	public function eraseUser(string $userName): int
	{
		$mode = $this->getUserMode();
		if ($mode === TAnalyticsUserMode::None || $userName === '') {
			return 0;
		}
		$id = $mode === TAnalyticsUserMode::Name ? TAnalyticsText::clean($userName, 64) : \substr($this->hash(\strtolower($userName), 'user'), 0, 64);
		return $this->getStore()->eraseUser($id);
	}

	/**
	 * Advertises the purge task to the cron module.
	 * @param mixed $sender the sender of the global event
	 * @param mixed $param the event parameter
	 * @return TCronTaskInfo the task that deletes rows older than `RetentionDays`
	 */
	public function fxGetCronTaskInfos($sender, $param)
	{
		return new TCronTaskInfo('analyticspurge', $this->getID() . '->purge', $this->getID(), 'Analytics purge', 'Deletes the analytics rows older than RetentionDays.');
	}

	/**
	 * @return TAnalyticsStore the store that writes the tables
	 */
	public function getStore(): TAnalyticsStore
	{
		if ($this->_store === null) {
			/** @var \Prado\Data\TDbConnection $connection */
			$connection = $this->getDbConnection();
			$this->_store = new TAnalyticsStore($connection, $this->getTablePrefix(), $this->getAutoCreateTables());
		}
		return $this->_store;
	}

	/**
	 * @return TAnalyticsReport the report that reads the tables
	 */
	public function getReport(): TAnalyticsReport
	{
		return $this->_report ??= new TAnalyticsReport($this->getStore());
	}

	/**
	 * Creates the filter of a report.
	 * @param string $range a range as {@see TAnalyticsFilter::fromRange()} reads it; empty for the last 28 days
	 * @param array<string, mixed> $dimensions dimension => the value sessions must have
	 * @throws TInvalidDataValueException when the text is no range
	 * @return TAnalyticsFilter the filter, counted from today in the time zone of the site
	 */
	public function createFilter(string $range = '', array $dimensions = []): TAnalyticsFilter
	{
		return TAnalyticsFilter::fromRange($range, $this->getToday(), $dimensions);
	}

	/**
	 * @return ?string the key of the hit of the current request; null when the request is not recorded
	 */
	public function getHitKey(): ?string
	{
		return $this->getIsTracking() ? ($this->_hit['key'] ?? $this->_written['key'] ?? null) : null;
	}

	/**
	 * @return bool whether the current request is recorded
	 */
	public function getIsTracking(): bool
	{
		return $this->_written !== null || ($this->_hit !== null && $this->resolveKind() !== null);
	}

	/**
	 * @return \DateTimeZone the time zone days and hours are counted in: `TimeZone`, else that of the clock
	 */
	public function getDateTimeZone(): \DateTimeZone
	{
		$name = $this->getTimeZone();
		return $name !== '' ? new \DateTimeZone($name) : $this->getClock()->now()->getTimezone();
	}

	/**
	 * @param int $time a Unix time
	 * @return int the day of the time: the days since 1970-01-01 in the time zone of the site
	 */
	public function dayOf(int $time): int
	{
		return \intdiv($time + $this->getDateTimeZone()->getOffset(new \DateTimeImmutable('@' . $time)), 86400);
	}

	/**
	 * @param int $time a Unix time
	 * @return int the hour of the day of the time, 0 to 23, in the time zone of the site
	 */
	public function hourOf(int $time): int
	{
		return \intdiv(($time + $this->getDateTimeZone()->getOffset(new \DateTimeImmutable('@' . $time))) % 86400, 3600);
	}

	/**
	 * @return int the current day
	 */
	public function getToday(): int
	{
		return $this->dayOf($this->getClock()->time());
	}

	/**
	 * @return ?string the name of the sqlite file in the runtime path that holds the tables without a `ConnectionID`
	 */
	protected function getSqliteDatabaseName(): ?string
	{
		return 'analytics.db';
	}

	/**
	 * @return bool whether requests are recorded. Defaults to true.
	 */
	public function getEnabled(): bool
	{
		return $this->_enabled;
	}

	/**
	 * @param mixed $value whether requests are recorded
	 */
	public function setEnabled($value): void
	{
		$this->_enabled = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return string the table prefix. Defaults to `analytics_`.
	 */
	public function getTablePrefix(): string
	{
		return $this->_tablePrefix;
	}

	/**
	 * @param mixed $value the table prefix: a letter or `_`, then letters, digits and `_`, 32 characters at most
	 * @throws TConfigurationException when the prefix is not valid
	 */
	public function setTablePrefix($value): void
	{
		$value = TPropertyValue::ensureString($value);
		TAnalyticsSchema::assertPrefix($value);
		$this->_tablePrefix = $value;
		$this->_store = $this->_report = null;
	}

	/**
	 * @return bool whether the tables are created on first use. Defaults to true.
	 */
	public function getAutoCreateTables(): bool
	{
		return $this->_autoCreateTables;
	}

	/**
	 * @param mixed $value whether the tables are created on first use
	 */
	public function setAutoCreateTables($value): void
	{
		$this->_autoCreateTables = TPropertyValue::ensureBoolean($value);
		$this->_store = $this->_report = null;
	}

	/**
	 * @return string the id of the collector and report service. Defaults to `analytics`.
	 */
	public function getServiceID(): string
	{
		return $this->_serviceID;
	}

	/**
	 * @param mixed $value the id of the collector and report service
	 * @throws TInvalidDataValueException when the id is not letters, digits, `_` and `-`
	 */
	public function setServiceID($value): void
	{
		$value = TPropertyValue::ensureString($value);
		if (\preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,31}$/D', $value) !== 1) {
			throw new TInvalidDataValueException('analytics_serviceid_invalid', $value);
		}
		$this->_serviceID = $value;
	}

	/**
	 * @return bool whether page views are recorded. Defaults to true.
	 */
	public function getTrackPageViews(): bool
	{
		return $this->_trackPageViews;
	}

	/**
	 * @param mixed $value whether page views are recorded
	 */
	public function setTrackPageViews($value): void
	{
		$this->_trackPageViews = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return bool whether postbacks are recorded, with the control and parameter that raised them. Defaults to true.
	 */
	public function getTrackPostBacks(): bool
	{
		return $this->_trackPostBacks;
	}

	/**
	 * @param mixed $value whether postbacks are recorded
	 */
	public function setTrackPostBacks($value): void
	{
		$this->_trackPostBacks = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return bool whether callbacks of active controls are recorded. Defaults to false.
	 */
	public function getTrackCallbacks(): bool
	{
		return $this->_trackCallbacks;
	}

	/**
	 * @param mixed $value whether callbacks of active controls are recorded
	 */
	public function setTrackCallbacks($value): void
	{
		$this->_trackCallbacks = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return bool whether the tracker script is added to pages. Defaults to true.
	 */
	public function getClientTracking(): bool
	{
		return $this->_clientTracking;
	}

	/**
	 * @param mixed $value whether the tracker script is added to pages
	 */
	public function setClientTracking($value): void
	{
		$this->_clientTracking = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return bool whether heat-map cells are collected. Defaults to false.
	 */
	public function getHeatMaps(): bool
	{
		return $this->_heatMaps;
	}

	/**
	 * @param mixed $value whether heat-map cells are collected
	 */
	public function setHeatMaps($value): void
	{
		$this->_heatMaps = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return string[] the kinds of heat-map cell collected: `click`, `scroll`, `move`. Defaults to `click` and `scroll`.
	 */
	public function getHeatMapKinds(): array
	{
		return $this->_heatMapKinds;
	}

	/**
	 * @param mixed $value the kinds of heat-map cell collected, as an array or a comma-separated list of `click`, `scroll` and `move`
	 * @throws TInvalidDataValueException when a kind is none of the three
	 */
	public function setHeatMapKinds($value): void
	{
		$kinds = $this->ensureList($value);
		foreach ($kinds as $kind) {
			if (!\in_array($kind, ['click', 'scroll', 'move'], true)) {
				throw new TInvalidDataValueException('analytics_heatkind_invalid', $kind);
			}
		}
		$this->_heatMapKinds = $kinds;
	}

	/**
	 * @return float the share of page views that collect heat-map cells, 0 to 1. Defaults to 1.
	 */
	public function getHeatMapSampleRate(): float
	{
		return $this->_heatMapSampleRate;
	}

	/**
	 * @param mixed $value the share of page views that collect heat-map cells; held to 0 through 1
	 */
	public function setHeatMapSampleRate($value): void
	{
		$this->_heatMapSampleRate = \max(0.0, \min(1.0, TPropertyValue::ensureFloat($value)));
	}

	/**
	 * @return string how a visitor is recognized, a {@see TAnalyticsIdentityMode} value. Defaults to `Cookie`.
	 */
	public function getIdentityMode(): string
	{
		return $this->_identityMode;
	}

	/**
	 * @param mixed $value how a visitor is recognized, a {@see TAnalyticsIdentityMode} value
	 */
	public function setIdentityMode($value): void
	{
		$this->_identityMode = TPropertyValue::ensureEnum($value, TAnalyticsIdentityMode::class);
	}

	/**
	 * @return string the name of the visitor cookie. Defaults to `_pa`.
	 */
	public function getCookieName(): string
	{
		return $this->_cookieName;
	}

	/**
	 * @param mixed $value the name of the visitor cookie
	 * @throws TInvalidDataValueException when the name is not letters, digits, `_` and `-`
	 */
	public function setCookieName($value): void
	{
		$value = TPropertyValue::ensureString($value);
		if (\preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/D', $value) !== 1) {
			throw new TInvalidDataValueException('analytics_cookiename_invalid', $value);
		}
		$this->_cookieName = $value;
	}

	/**
	 * @return int the lifetime of the visitor cookie, in seconds. Defaults to 34128000, which is 395 days.
	 */
	public function getCookieLifetime(): int
	{
		return $this->_cookieLifetime;
	}

	/**
	 * @param mixed $value the lifetime of the visitor cookie, in seconds; at least 60
	 */
	public function setCookieLifetime($value): void
	{
		$this->_cookieLifetime = \max(60, TPropertyValue::ensureInteger($value));
	}

	/**
	 * @return int the seconds without activity after which a session ends. Defaults to 1800.
	 */
	public function getSessionTimeout(): int
	{
		return $this->_sessionTimeout;
	}

	/**
	 * @param mixed $value the seconds without activity after which a session ends; at least 60
	 */
	public function setSessionTimeout($value): void
	{
		$this->_sessionTimeout = \max(60, TPropertyValue::ensureInteger($value));
	}

	/**
	 * @return bool whether a request with `DNT: 1` or `Sec-GPC: 1` is not recorded. Defaults to true.
	 */
	public function getHonorDoNotTrack(): bool
	{
		return $this->_honorDoNotTrack;
	}

	/**
	 * @param mixed $value whether a request with `DNT: 1` or `Sec-GPC: 1` is not recorded
	 */
	public function setHonorDoNotTrack($value): void
	{
		$this->_honorDoNotTrack = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return string the id of the module whose `isGranted($category)` gives the consent of the visitor, such as prado-privacy's `TConsentModule`; empty for none
	 */
	public function getConsentModule(): string
	{
		return $this->_consentModule;
	}

	/**
	 * @param mixed $value the id of the consent module; empty for none
	 */
	public function setConsentModule($value): void
	{
		$this->_consentModule = \trim(TPropertyValue::ensureString($value));
	}

	/**
	 * @return string the consent category of analytics. Defaults to `analytics`.
	 */
	public function getConsentCategory(): string
	{
		return $this->_consentCategory;
	}

	/**
	 * @param mixed $value the consent category of analytics
	 */
	public function setConsentCategory($value): void
	{
		$this->_consentCategory = \trim(TPropertyValue::ensureString($value));
	}

	/**
	 * @return string the consent category of heat maps; empty for that of analytics
	 */
	public function getHeatMapConsentCategory(): string
	{
		return $this->_heatMapConsentCategory;
	}

	/**
	 * @param mixed $value the consent category of heat maps; empty for that of analytics
	 */
	public function setHeatMapConsentCategory($value): void
	{
		$this->_heatMapConsentCategory = \trim(TPropertyValue::ensureString($value));
	}

	/**
	 * @return bool whether a request the consent module denies is recorded with no cookie. Defaults to false.
	 */
	public function getAnonymousWithoutConsent(): bool
	{
		return $this->_anonymousWithoutConsent;
	}

	/**
	 * @param mixed $value whether a request the consent module denies is recorded with no cookie
	 */
	public function setAnonymousWithoutConsent($value): void
	{
		$this->_anonymousWithoutConsent = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return string what a session keeps of the address, a {@see TAnalyticsIpMode} value. Defaults to `None`.
	 */
	public function getIpMode(): string
	{
		return $this->_ipMode;
	}

	/**
	 * @param mixed $value what a session keeps of the address, a {@see TAnalyticsIpMode} value
	 */
	public function setIpMode($value): void
	{
		$this->_ipMode = TPropertyValue::ensureEnum($value, TAnalyticsIpMode::class);
	}

	/**
	 * @return string what a session keeps of the user, a {@see TAnalyticsUserMode} value. Defaults to `Hash`.
	 */
	public function getUserMode(): string
	{
		return $this->_userMode;
	}

	/**
	 * @param mixed $value what a session keeps of the user, a {@see TAnalyticsUserMode} value
	 */
	public function setUserMode($value): void
	{
		$this->_userMode = TPropertyValue::ensureEnum($value, TAnalyticsUserMode::class);
	}

	/**
	 * @return bool whether automated clients are recorded. Defaults to false.
	 */
	public function getTrackBots(): bool
	{
		return $this->_trackBots;
	}

	/**
	 * @param mixed $value whether automated clients are recorded
	 */
	public function setTrackBots($value): void
	{
		$this->_trackBots = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return string[] the patterns of the paths that are not recorded; `*` stands for any text. A pattern is matched against the URL path and against the path as it is recorded, which has the page of the page service in its query (`/index.php?page=Admin.*`).
	 */
	public function getExcludePaths(): array
	{
		return $this->_excludePaths;
	}

	/**
	 * @param mixed $value the URL path patterns that are not recorded, as an array or a comma-separated list
	 */
	public function setExcludePaths($value): void
	{
		$this->_excludePaths = $this->ensureList($value);
	}

	/**
	 * @return string[] the address patterns that are not recorded; `*` stands for any text, as in `10.0.*`
	 */
	public function getExcludeIps(): array
	{
		return $this->_excludeIps;
	}

	/**
	 * @param mixed $value the address patterns that are not recorded, as an array or a comma-separated list
	 */
	public function setExcludeIps($value): void
	{
		$this->_excludeIps = $this->ensureList($value);
	}

	/**
	 * @return string[] the roles whose users are not recorded
	 */
	public function getExcludeRoles(): array
	{
		return $this->_excludeRoles;
	}

	/**
	 * @param mixed $value the roles whose users are not recorded, as an array or a comma-separated list
	 */
	public function setExcludeRoles($value): void
	{
		$this->_excludeRoles = $this->ensureList($value);
	}

	/**
	 * @return string[] the query parameters that are part of the path of a hit
	 */
	public function getQueryParameters(): array
	{
		return $this->_queryParameters;
	}

	/**
	 * @param mixed $value the query parameters that are part of the path of a hit, as an array or a comma-separated list
	 */
	public function setQueryParameters($value): void
	{
		$this->_queryParameters = $this->ensureList($value);
	}

	/**
	 * @return string[] the query parameters that hold a site search phrase. Defaults to `q`, `s`, `search`, `query`.
	 */
	public function getSearchParameters(): array
	{
		return $this->_searchParameters;
	}

	/**
	 * @param mixed $value the query parameters that hold a site search phrase, as an array or a comma-separated list; a page view with one records a `search` event
	 */
	public function setSearchParameters($value): void
	{
		$this->_searchParameters = $this->ensureList($value);
	}

	/**
	 * @return string[] the hosts of the site beside the one of the request; a referrer on one is no source
	 */
	public function getInternalHosts(): array
	{
		return $this->_internalHosts;
	}

	/**
	 * @param mixed $value the further hosts of the site, as an array or a comma-separated list
	 */
	public function setInternalHosts($value): void
	{
		$this->_internalHosts = $this->ensureList($value);
	}

	/**
	 * @return string the request header that holds the country of the visitor, such as `CF-IPCountry`; empty for none
	 */
	public function getCountryHeader(): string
	{
		return $this->_countryHeader;
	}

	/**
	 * @param mixed $value the request header that holds the country of the visitor; empty for none
	 */
	public function setCountryHeader($value): void
	{
		$this->_countryHeader = \trim(TPropertyValue::ensureString($value));
	}

	/**
	 * @return string the request header a trusted proxy sets to the address of the visitor, such as `X-Forwarded-For`; empty for the address of the connection
	 */
	public function getClientIpHeader(): string
	{
		return $this->_clientIpHeader;
	}

	/**
	 * @param mixed $value the request header a trusted proxy sets to the address of the visitor; empty for the address of the connection
	 */
	public function setClientIpHeader($value): void
	{
		$this->_clientIpHeader = \trim(TPropertyValue::ensureString($value));
	}

	/**
	 * @return string the time zone days and hours are counted in, such as `America/Denver`; empty for that of the application clock
	 */
	public function getTimeZone(): string
	{
		return $this->_timeZone;
	}

	/**
	 * @param mixed $value the time zone days and hours are counted in; empty for that of the application clock
	 * @throws TInvalidDataValueException when the name is no time zone
	 */
	public function setTimeZone($value): void
	{
		$value = \trim(TPropertyValue::ensureString($value));
		if ($value !== '' && !\in_array($value, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
			throw new TInvalidDataValueException('analytics_timezone_invalid', $value);
		}
		$this->_timeZone = $value;
	}

	/**
	 * @return int the days rows are kept; 0 keeps them. Defaults to 0.
	 */
	public function getRetentionDays(): int
	{
		return $this->_retentionDays;
	}

	/**
	 * @param mixed $value the days rows are kept; 0 keeps them
	 */
	public function setRetentionDays($value): void
	{
		$this->_retentionDays = \max(0, TPropertyValue::ensureInteger($value));
	}

	/**
	 * @return string[] the roles whose users view the reports. Defaults to `Administrator`.
	 */
	public function getViewRoles(): array
	{
		return $this->_viewRoles;
	}

	/**
	 * @param mixed $value the roles whose users view the reports, as an array or a comma-separated list
	 */
	public function setViewRoles($value): void
	{
		$this->_viewRoles = $this->ensureList($value);
	}

	/**
	 * @return string[] the names of the users who view the reports; `*` admits everyone, guests included
	 */
	public function getViewUsers(): array
	{
		return $this->_viewUsers;
	}

	/**
	 * @param mixed $value the names of the users who view the reports, as an array or a comma-separated list; `*` admits everyone, guests included, which suits a development site only
	 */
	public function setViewUsers($value): void
	{
		$this->_viewUsers = $this->ensureList($value);
	}

	/**
	 * @return bool whether the manager is added to the pages of a user who views the reports. Defaults to true.
	 */
	public function getShowManager(): bool
	{
		return $this->_showManager;
	}

	/**
	 * @param mixed $value whether the manager is added to the pages of a user who views the reports
	 */
	public function setShowManager($value): void
	{
		$this->_showManager = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return string the URL of the page that holds the dashboard, which the manager links to; empty for no link
	 */
	public function getDashboardUrl(): string
	{
		return $this->_dashboardUrl;
	}

	/**
	 * @param mixed $value the URL of the page that holds the dashboard; empty for no link
	 */
	public function setDashboardUrl($value): void
	{
		$this->_dashboardUrl = \trim(TPropertyValue::ensureString($value));
	}

	/**
	 * @return array<string, string> goal name => a page path in which `*` stands for any text, or `event:` and an event name
	 */
	public function getGoals(): array
	{
		return $this->_goals;
	}

	/**
	 * @param mixed $value the goals, as an array or a JSON object of goal name => a page path or `event:` and an event name
	 * @throws TInvalidDataValueException when the value is neither, or a goal is no text
	 */
	public function setGoals($value): void
	{
		$goals = [];
		foreach ($this->ensureMap($value, 'Goals') as $name => $match) {
			if (!\is_string($match) || \trim($match) === '') {
				throw new TInvalidDataValueException('analytics_map_invalid', 'Goals');
			}
			$goals[(string) $name] = \trim($match);
		}
		$this->_goals = $goals;
	}

	/**
	 * @return array<string, string[]> funnel name => its steps, each a page path or `event:` and an event name
	 */
	public function getFunnels(): array
	{
		return $this->_funnels;
	}

	/**
	 * @param mixed $value the funnels, as an array or a JSON object of funnel name => a list of steps
	 * @throws TInvalidDataValueException when the value is neither, or a funnel is no list of text
	 */
	public function setFunnels($value): void
	{
		$funnels = [];
		foreach ($this->ensureMap($value, 'Funnels') as $name => $steps) {
			if (!\is_array($steps) || $steps === [] || \array_filter($steps, fn ($step): bool => !\is_string($step) || \trim($step) === '') !== []) {
				throw new TInvalidDataValueException('analytics_map_invalid', 'Funnels');
			}
			$funnels[(string) $name] = \array_values(\array_map('trim', $steps));
		}
		$this->_funnels = $funnels;
	}

	/**
	 * @param mixed $value an array or a comma-separated list
	 * @return string[] its entries, trimmed, without the empty ones
	 */
	protected function ensureList($value): array
	{
		if (!\is_array($value)) {
			$value = \explode(',', TPropertyValue::ensureString($value));
		}
		$list = [];
		foreach ($value as $entry) {
			$entry = \trim((string) $entry);
			if ($entry !== '') {
				$list[] = $entry;
			}
		}
		return $list;
	}

	/**
	 * @param mixed $value an array or a JSON object
	 * @param string $property the property, for the error message
	 * @throws TInvalidDataValueException when the value is neither
	 * @return array<mixed> the array
	 */
	protected function ensureMap($value, string $property): array
	{
		if (\is_string($value)) {
			$value = \trim($value) === '' ? [] : \json_decode($value, true);
		}
		if (!\is_array($value)) {
			throw new TInvalidDataValueException('analytics_map_invalid', $property);
		}
		return $value;
	}
}
