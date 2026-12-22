<?php
/**
 * Service products from the catalog (tag Service / Services).
 * Cards use the same look as the sample service cards. Contact us opens a modal
 * with the full description and the TargetWeb lead form.
 *
 * @package Almanac
 */

$items  = function_exists( 'vss_service_catalog_items' ) ? vss_service_catalog_items() : array();
$crm_on = $items && function_exists( 'vss_service_crm_enabled' ) && vss_service_crm_enabled();
if ( ! $items ) {
	return;
}
?>
<section class="tw-section" style="padding-bottom:28px;">
	<div class="tw-container tw-grid tw-grid--card">
		<?php foreach ( $items as $item ) : ?>
			<div class="tw-card tw-svc-card">
				<div class="tw-callout-title" style="margin-bottom:8px;font-size:0.9375rem;"><?php echo esc_html( $item['title'] ); ?></div>
				<?php if ( '' !== $item['short'] ) : ?>
					<p class="tw-callout-desc" style="font-size:0.8125rem;"><?php echo esc_html( $item['short'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $item['price'] ) : ?>
					<div class="tw-svc-card__price"><?php echo esc_html( $item['price'] ); ?></div>
				<?php endif; ?>
				<div class="tw-svc-card__actions">
					<?php if ( $crm_on ) : ?>
						<div id="tw-svc-full-<?php echo absint( $item['id'] ); ?>" hidden><?php echo $item['full']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized with wp_kses_post() when built. ?></div>
						<button type="button" class="tw-btn tw-btn-primary" data-svc-open data-tw-crm-open data-product-id="<?php echo absint( $item['id'] ); ?>" data-product="<?php echo esc_attr( $item['title'] ); ?>" data-svc-title="<?php echo esc_attr( $item['title'] ); ?>" data-svc-price="<?php echo esc_attr( $item['price'] ); ?>" data-svc-full="tw-svc-full-<?php echo absint( $item['id'] ); ?>"><?php esc_html_e( 'Contact us', 'targetweb-almanac' ); ?></button>
					<?php else : ?>
						<a class="tw-btn tw-btn-primary" href="<?php echo esc_url( add_query_arg( 'product', rawurlencode( $item['title'] ), home_url( '/contact/' ) ) ); ?>"><?php esc_html_e( 'Contact us', 'targetweb-almanac' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</section>

<?php if ( $crm_on ) : ?>
<div class="tw-svc-modal" data-svc-modal hidden>
	<div class="tw-svc-modal__backdrop" data-svc-close></div>
	<div class="tw-svc-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="tw-svc-modal-title">
		<button type="button" class="tw-svc-modal__close" data-svc-close aria-label="<?php esc_attr_e( 'Close', 'targetweb-almanac' ); ?>">&times;</button>
		<div class="tw-svc-modal__grid">
			<div class="tw-svc-modal__details">
				<h2 id="tw-svc-modal-title" data-svc-modal-title></h2>
				<p class="tw-svc-modal__price" data-svc-modal-price></p>
				<div class="tw-svc-modal__copy" data-svc-modal-copy></div>
			</div>
			<div class="tw-svc-modal__form">
				<?php // The TargetWeb plugin fills #leads-form-div and picks up the product from the clicked button. ?>
				<div id="tw-crm-popup">
					<div id="leads-form-div"></div>
				</div>
			</div>
		</div>
	</div>
</div>
<script>
( function () {
	var modal = document.querySelector( '[data-svc-modal]' );
	if ( ! modal ) { return; }
	var title = modal.querySelector( '[data-svc-modal-title]' );
	var price = modal.querySelector( '[data-svc-modal-price]' );
	var copy  = modal.querySelector( '[data-svc-modal-copy]' );
	var closeBtn = modal.querySelector( '.tw-svc-modal__close' );
	var opener = null;

	function openModal( trigger ) {
		var full = document.getElementById( trigger.getAttribute( 'data-svc-full' ) || '' );
		opener = trigger;
		title.textContent = trigger.getAttribute( 'data-svc-title' ) || '';
		price.textContent = trigger.getAttribute( 'data-svc-price' ) || '';
		price.hidden = ! price.textContent;
		copy.innerHTML = full ? full.innerHTML : '';
		copy.hidden = ! copy.textContent.trim();
		modal.hidden = false;
		document.body.classList.add( 'tw-svc-open' );
		closeBtn.focus();
	}
	function closeModal() {
		modal.hidden = true;
		document.body.classList.remove( 'tw-svc-open' );
		if ( opener ) { opener.focus(); }
	}
	document.addEventListener( 'click', function ( e ) {
		var trigger = e.target.closest( '[data-svc-open]' );
		if ( trigger ) { openModal( trigger ); return; }
		if ( ! modal.hidden && e.target.closest( '[data-svc-close]' ) ) { closeModal(); }
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( ! modal.hidden && 'Escape' === e.key ) { closeModal(); }
	} );
} )();
</script>
<?php endif; ?>
