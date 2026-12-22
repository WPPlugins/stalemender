<?php
/**
 * Plugin container.
 *
 * @package Stalemender
 */

namespace Stalemender;

defined( 'ABSPATH' ) || exit;

use Stalemender\Admin\Assets;
use Stalemender\Admin\DashboardWidget;
use Stalemender\Admin\Menu;
use Stalemender\Admin\Notices;
use Stalemender\Admin\PrivacyPolicy;
use Stalemender\Ai\Client as AiClient;
use Stalemender\Cli\Commands;
use Stalemender\Db\AiUsageRepository;
use Stalemender\Db\LinkRepository;
use Stalemender\Db\NoteRepository;
use Stalemender\Db\ScanRepository;
use Stalemender\Db\Schema;
use Stalemender\Db\ScoreRepository;
use Stalemender\Integrations\Gsc\Client as GscClient;
use Stalemender\Integrations\Gsc\ServiceAccountAuth;
use Stalemender\Integrations\Gsc\Sync;
use Stalemender\Jobs\DigestJob;
use Stalemender\Jobs\GscSyncJob;
use Stalemender\Jobs\PruneJob;
use Stalemender\Jobs\ScanManager;
use Stalemender\Rest\AiController;
use Stalemender\Rest\AuditController;
use Stalemender\Rest\ScanController;
use Stalemender\Rest\SettingsController;
use Stalemender\Services\CsvExporter;
use Stalemender\Services\Duplicates;
use Stalemender\Services\LinkIndexer;
use Stalemender\Services\RefreshList;
use Stalemender\Services\ReviewSchedule;
use Stalemender\Services\SavedViews;
use Stalemender\Services\Scanner;
use Stalemender\Services\Scorer;
use Stalemender\Services\Settings;
use Stalemender\Services\TextExtractor;

/**
 * Wires services together. Singleton.
 */
final class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Services keyed by class name.
	 *
	 * @var array<string, object>
	 */
	private $services = array();

	/**
	 * Get or create the instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Get a service, creating it lazily.
	 *
	 * @param string $class_name Class name.
	 * @return object
	 */
	public function get( string $class_name ) {
		if ( ! isset( $this->services[ $class_name ] ) ) {
			$this->services[ $class_name ] = $this->make( $class_name );
		}
		return $this->services[ $class_name ];
	}

	/**
	 * Replace a service (tests).
	 *
	 * @param string $class_name Class name.
	 * @param object $service Instance.
	 */
	public function set( string $class_name, $service ): void {
		$this->services[ $class_name ] = $service;
	}

	/**
	 * Build a service with dependencies.
	 *
	 * @param string $class_name Class name.
	 * @return object
	 */
	private function make( string $class_name ) {
		switch ( $class_name ) {
			case ReviewSchedule::class:
				return new ReviewSchedule( $this->get( Settings::class ) );
			case ScoreRepository::class:
				return new ScoreRepository( $this->get( ReviewSchedule::class ) );
			case TextExtractor::class:
				return new TextExtractor( $this->get( LinkIndexer::class ) );
			case Scorer::class:
				return new Scorer( $this->get( Settings::class ) );
			case Duplicates::class:
				return new Duplicates( $this->get( ScoreRepository::class ) );
			case Scanner::class:
				return new Scanner( $this->get( Settings::class ), $this->get( TextExtractor::class ), $this->get( Scorer::class ), $this->get( ScoreRepository::class ), $this->get( LinkRepository::class ), $this->get( Duplicates::class ) );
			case RefreshList::class:
				return new RefreshList( $this->get( ScoreRepository::class ), $this->get( Settings::class ) );
			case CsvExporter::class:
				return new CsvExporter( $this->get( ScoreRepository::class ) );
			case GscClient::class:
				return new GscClient( $this->get( ServiceAccountAuth::class ) );
			case Sync::class:
				return new Sync( $this->get( GscClient::class ), $this->get( Settings::class ), $this->get( ScoreRepository::class ), $this->get( LinkIndexer::class ) );
			case AiClient::class:
				return new AiClient( $this->get( Settings::class ) );
			case ScanManager::class:
				return new ScanManager( $this->get( Settings::class ), $this->get( ScanRepository::class ), $this->get( ScoreRepository::class ), $this->get( LinkRepository::class ), $this->get( Scanner::class ) );
			case GscSyncJob::class:
				return new GscSyncJob( $this->get( Sync::class ) );
			case PruneJob::class:
				return new PruneJob( $this->get( Settings::class ), $this->get( ScoreRepository::class ), $this->get( NoteRepository::class ), $this->get( ScanRepository::class ) );
			case DigestJob::class:
				return new DigestJob( $this->get( Settings::class ), $this->get( ScoreRepository::class ), $this->get( ScanRepository::class ), $this->get( RefreshList::class ) );
			case AuditController::class:
				return new AuditController( $this->get( ScoreRepository::class ), $this->get( NoteRepository::class ), $this->get( LinkRepository::class ), $this->get( Scanner::class ), $this->get( RefreshList::class ), $this->get( SavedViews::class ), $this->get( CsvExporter::class ) );
			case ScanController::class:
				return new ScanController( $this->get( ScanManager::class ), $this->get( ScanRepository::class ) );
			case AiController::class:
				return new AiController( $this->get( AiClient::class ), $this->get( Scanner::class ), $this->get( ScoreRepository::class ), $this->get( NoteRepository::class ) );
			case SettingsController::class:
				return new SettingsController( $this->get( Settings::class ), $this->get( GscClient::class ), $this->get( Sync::class ) );
			case Assets::class:
				return new Assets( $this->get( Settings::class ) );
			case PrivacyPolicy::class:
				return new PrivacyPolicy();
			case Notices::class:
				return new Notices( $this->get( ScanRepository::class ) );
			case DashboardWidget::class:
				return new DashboardWidget( $this->get( ScoreRepository::class ), $this->get( RefreshList::class ) );
			case Commands::class:
				return new Commands( $this );
			default:
				return new $class_name();
		}
	}

	/**
	 * Register hooks.
	 */
	private function boot(): void {
		Schema::maybe_upgrade();

		$this->get( ScanManager::class )->register_hooks();
		$this->get( GscSyncJob::class )->register_hooks();
		$this->get( PruneJob::class )->register_hooks();
		$this->get( DigestJob::class )->register_hooks();

		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'on_settings_saved' ), 10, 2 );

		if ( is_admin() ) {
			$this->get( Menu::class )->register_hooks();
			$this->get( Assets::class )->register_hooks();
			$this->get( Notices::class )->register_hooks();
			$this->get( PrivacyPolicy::class )->register_hooks();
			$this->get( DashboardWidget::class )->register_hooks();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$this->get( Commands::class )->register();
		}
	}

	/**
	 * Register REST controllers.
	 */
	public function register_rest(): void {
		foreach ( array( AuditController::class, ScanController::class, AiController::class, SettingsController::class ) as $controller ) {
			$this->get( $controller )->register_routes();
		}
	}

	/**
	 * Settings saved: reschedule jobs and reset scorer.
	 *
	 * @param mixed $old Old.
	 * @param mixed $new_value New.
	 */
	public function on_settings_saved( $old, $new_value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		$this->get( Scorer::class )->reset();
		$new_value = is_array( $new_value ) ? $new_value : array();
		if ( ! empty( $new_value['gsc_enabled'] ) ) {
			GscSyncJob::schedule();
		} else {
			GscSyncJob::unschedule();
		}
		if ( ! empty( $new_value['digest_email'] ) ) {
			DigestJob::schedule();
		} else {
			DigestJob::unschedule();
		}
	}

	/**
	 * Activation.
	 */
	public static function activate(): void {
		Schema::install();
		Settings::ensure_defaults();
		PruneJob::schedule();
		$settings = Settings::get_all();
		if ( ! empty( $settings['gsc_enabled'] ) ) {
			GscSyncJob::schedule();
		}
		if ( ! empty( $settings['digest_email'] ) ) {
			DigestJob::schedule();
		}
		update_option( 'stalemender_activated_at', time(), false );
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate(): void {
		PruneJob::unschedule();
		GscSyncJob::unschedule();
		DigestJob::unschedule();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( ScanManager::HOOK );
		}
		delete_option( ScanManager::STATE );
	}
}
