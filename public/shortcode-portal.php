<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Portal_Shortcode {

	public static function init() {
		add_shortcode( 'kintlora_portal', array( __CLASS__, 'render' ) );
	}

	public static function render() {
		$rest_url = esc_url( rest_url( 'kintlora/v1/returns/submit' ) );
		ob_start();
		?>
		<div class="kintlora-portal" style="max-width:520px;margin:24px auto;padding:24px;border:1px solid #e5e7eb;border-radius:8px;">
			<h3 style="margin-top:0;"><?php echo esc_html__( 'Track Order & Request a Return', 'kintlora-for-woocommerce' ); ?></h3>
			<form id="kintlora-return-form">
				<p>
					<label for="kl-order-id"><?php echo esc_html__( 'Order Number', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-order-id" name="order_id" type="number" required style="width:100%;padding:8px;">
				</p>
				<p>
					<label for="kl-email"><?php echo esc_html__( 'Billing Email', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-email" name="email" type="email" required style="width:100%;padding:8px;">
				</p>
				<p>
					<label for="kl-reason"><?php echo esc_html__( 'Reason', 'kintlora-for-woocommerce' ); ?></label><br>
					<select id="kl-reason" name="reason" required style="width:100%;padding:8px;">
						<option value="wrong_size"><?php echo esc_html__( 'Wrong size / fit', 'kintlora-for-woocommerce' ); ?></option>
						<option value="damaged"><?php echo esc_html__( 'Arrived damaged', 'kintlora-for-woocommerce' ); ?></option>
						<option value="not_as_expected"><?php echo esc_html__( 'Not as expected', 'kintlora-for-woocommerce' ); ?></option>
						<option value="late_delivery"><?php echo esc_html__( 'Delayed / missing package', 'kintlora-for-woocommerce' ); ?></option>
					</select>
				</p>
				<p>
					<label for="kl-note"><?php echo esc_html__( 'Details (optional)', 'kintlora-for-woocommerce' ); ?></label><br>
					<textarea id="kl-note" name="note" rows="3" style="width:100%;padding:8px;"></textarea>
				</p>
				<button type="submit" style="padding:10px 18px;cursor:pointer;"><?php echo esc_html__( 'Submit Request', 'kintlora-for-woocommerce' ); ?></button>
				<p id="kl-feedback" style="margin-top:12px;"></p>
			</form>
		</div>
		<script>
		(function(){
			var form = document.getElementById('kintlora-return-form');
			if (!form) return;
			form.addEventListener('submit', function(e){
				e.preventDefault();
				var fb = document.getElementById('kl-feedback');
				fb.textContent = 'Submitting...';
				fetch('<?php echo $rest_url; ?>', {
					method: 'POST',
					headers: {'Content-Type': 'application/json'},
					body: JSON.stringify({
						order_id: form.order_id.value,
						email: form.email.value,
						reason: form.reason.value,
						note: form.note.value
					})
				})
				.then(function(r){ return r.json(); })
				.then(function(d){ fb.textContent = d.message || 'Done.'; })
				.catch(function(){ fb.textContent = 'Unable to submit request right now.'; });
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}
}
