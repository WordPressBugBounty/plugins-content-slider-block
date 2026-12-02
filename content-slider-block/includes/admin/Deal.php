<?php
namespace CSB\Admin;

if ( !defined( 'ABSPATH' ) ) { exit; }

/**
 * Deal class
 * Holds the current sale and adds its page under the plugin menu while the sale runs.
 *
 * @package CSB\Admin
 */
class Deal {
	/**
	 * Admin page slug. Contains the plugin slug so the dashboard assets load on it.
	 */
	const SLUG = 'content-slider-block-deal';

	/**
	 * Slug of the plugin's dashboard page. The sale page is listed right after it.
	 */
	const DASHBOARD = 'content-slider-block';

	/**
	 * Parent menu of the sale page, the same one the dashboard sits under.
	 */
	const PARENT = 'tools.php';

	/**
	 * Last second of the sale.
	 */
	const END = '2026-12-07 23:59:59 UTC';

	/**
	 * Discount percentage.
	 */
	const DISCOUNT = 45;

	/**
	 * Bigger discount for lifetime plans, for the "up to" version of the sale; 0 turns it off.
	 * Set it to 60 and the sale reads "Up to 60%": lifetime plans get 60% off, yearly and monthly keep DISCOUNT.
	 */
	const UP_TO = 0;

	/**
	 * Coupon passed to the checkout.
	 */
	const COUPON = 'BFCM2026';

	/**
	 * Constructor.
	 * Registers the menu after the plugin's other submenus.
	 */
	public function __construct() {
		add_action( 'admin_menu', [ $this, 'adminMenu' ], 20 );
	}

	/**
	 * Unix timestamp of the end of the sale.
	 *
	 * @return int
	 */
	public static function endTime() {
		return (int) strtotime( self::END );
	}

	/**
	 * Whether the sale should be shown: it has not ended and the site is not on Pro.
	 *
	 * @return bool
	 */
	public static function isActive() {
		if ( time() > self::endTime() ) {
			return false;
		}

		return ! ( function_exists( 'csb_fs' ) && csb_fs()->can_use_premium_code() );
	}

	/**
	 * Whether the "up to" version of the sale is on.
	 *
	 * @return bool
	 */
	public static function isUpTo() {
		return self::UP_TO > self::DISCOUNT;
	}

	/**
	 * The discount as it reads inside a sentence: "45%" or "up to 60%".
	 *
	 * @return string
	 */
	public static function offText() {
		return self::isUpTo()
			/* translators: %d: Lifetime discount percentage. */
			? sprintf( __( 'up to %d%%', 'content-slider-block' ), self::UP_TO )
			/* translators: %d: Discount percentage. */
			: sprintf( __( '%d%%', 'content-slider-block' ), self::DISCOUNT );
	}

	/**
	 * Address of the sale page in the admin area.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg( 'page', self::SLUG, admin_url( self::PARENT ) );
	}

	/**
	 * Adds the sale submenu page.
	 *
	 * @return void
	 */
	public function adminMenu() {
		if ( ! self::isActive() ) {
			return;
		}

		$badge = self::isUpTo()
			/* translators: %d: Lifetime discount percentage. */
			? sprintf( __( 'UP TO %d%%', 'content-slider-block' ), self::UP_TO )
			/* translators: %d: Discount percentage. */
			: sprintf( __( '%d%% OFF', 'content-slider-block' ), self::DISCOUNT );

		$menu = self::PARENT;

		add_submenu_page(
			$menu,
			__( 'Black Friday Deal - Content Slider Block', 'content-slider-block' ),
			self::childItem( $menu, esc_html__( 'Black Friday', 'content-slider-block' ) . ' <span style="display:inline-block;margin-left:2px;padding:0 5px;border-radius:9px;background:#7047eb;color:#fff;font-size:9px;font-weight:700;line-height:17px;vertical-align:1px;">' . esc_html( $badge ) . '</span>' ),
			'manage_options',
			self::SLUG,
			[ $this, 'renderPage' ],
			self::position( $menu )
		);
	}

	/**
	 * Marks the sale page as one of the plugin's own items when the plugin sits inside a shared menu such as Tools,
	 * with the same arrow Freemius puts before Contact Us and Upgrade. The arrow gets its own column so the pill
	 * wraps under the label, not under the arrow. Left as is in the plugin's own top-level menu.
	 *
	 * @param string $menu  Parent menu slug.
	 * @param string $title Menu title HTML.
	 * @return string
	 */
	private static function childItem( $menu, $title ) {
		if ( false !== strpos( $menu, '?' ) ) {
			return $title;
		}

		$arrow = is_rtl() ? '&#8626;' : '&#8627;';

		return '<span style="display:flex;"><span aria-hidden="true" style="flex:none;padding:0 5px;">' . $arrow . '</span><span>' . $title . '</span></span>';
	}

	/**
	 * Menu position right after the plugin's dashboard item, so the sale page is listed with the plugin's other
	 * pages instead of at the end of a shared menu. Freemius later puts its own items (Contact Us, Upgrade) between
	 * the dashboard and everything after it, which leaves the sale page last in the plugin's group.
	 *
	 * @param string $menu Parent menu slug.
	 * @return int|null Null appends the item to the end.
	 */
	private static function position( $menu ) {
		global $submenu;

		$index = array_search( self::DASHBOARD, array_column( $submenu[ $menu ] ?? [], 2 ), true );

		return false === $index ? null : $index + 1;
	}

	/**
	 * Renders the container for the sale page React app.
	 *
	 * @return void
	 */
	public function renderPage() {
		$info = [
			'version'		=> CSB_VERSION,
			'endTime'		=> self::endTime() * 1000,
			'discount'		=> self::DISCOUNT,
			'upTo'			=> self::isUpTo() ? self::UP_TO : 0,
			'coupon'		=> self::COUPON,
			'dashboardUrl'	=> admin_url( 'tools.php?page=content-slider-block#/welcome' ),
		];
		?>
		<div id='csbDeal' data-info='<?php echo esc_attr( wp_json_encode( $info ) ); ?>'></div>
		<?php
	}
}
new Deal();
