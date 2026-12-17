<?php
/** Conceptual layered plan: the page's one live thing. Presentation only; no engineering check. */
defined( 'ABSPATH' ) || exit;
$layers = array( 'iiee' => __( 'Eléctricas', 'mep-child' ), 'iiss' => __( 'Sanitarias', 'mep-child' ), 'iimm' => __( 'Mecánicas', 'mep-child' ), 'estructuras' => __( 'Estructuras', 'mep-child' ) );
// Elementor places the controls under the copy and the plan in the other column: part "controls" or "plan"; any other value prints both.
$part = isset( $args['part'] ) ? $args['part'] : 'all';
?>
<div class="mep-layer-plan">
<?php if ( 'plan' !== $part ) : ?>
	<div class="layer-controls" role="group" aria-label="<?php esc_attr_e( 'Capas del plano conceptual', 'mep-child' ); ?>">
		<?php foreach ( $layers as $slug => $label ) : ?>
			<button class="layer-button" type="button" data-layer="<?php echo esc_attr( $slug ); ?>" aria-pressed="true"><?php echo esc_html( $label ); ?></button>
		<?php endforeach; ?>
	</div>
	<p class="layer-status" data-layer-status aria-live="polite"><?php esc_html_e( 'Esquema conceptual con las cuatro disciplinas superpuestas.', 'mep-child' ); ?></p>
	<button class="layer-reset" type="button" data-layer-reset><?php esc_html_e( 'Mostrar todas', 'mep-child' ); ?></button>
<?php endif; ?>
<?php if ( 'controls' !== $part ) : ?>
<div class="plan-shell"><svg viewBox="0 0 640 455" role="img" aria-labelledby="plan-title plan-desc"><title id="plan-title">Plano conceptual con cuatro disciplinas</title><desc id="plan-desc">Una planta de demostración para superponer recorridos eléctricos, sanitarios, mecánicos y elementos estructurales. No realiza cálculos ni detecta interferencias.</desc><path class="plan-room" d="M55 55h530v330H55z"/><path class="plan-room" d="M55 55h180v170H55zM405 55h180v170H405zM55 305h180v80H55zM405 305h180v80H405z"/><path d="M235 55v90m0 80v80m170-250v90m0 80v80M55 225h100m80 0h170m100 0h80M235 305h170" stroke="#92adbf" stroke-width="5" fill="none"/><text x="94" y="130" class="plan-label">Ambiente A</text><text x="445" y="130" class="plan-label">Ambiente B</text><text x="270" y="265" class="plan-label">Circulación</text><text x="90" y="352" class="plan-label">Servicios</text><text x="430" y="352" class="plan-label">Área técnica</text>
  <g class="plan-layer" data-plan-layer="estructuras"><g fill="#b5c9d8"><rect x="43" y="43" width="25" height="25"/><rect x="223" y="43" width="25" height="25"/><rect x="393" y="43" width="25" height="25"/><rect x="573" y="43" width="25" height="25"/><rect x="43" y="373" width="25" height="25"/><rect x="223" y="373" width="25" height="25"/><rect x="393" y="373" width="25" height="25"/><rect x="573" y="373" width="25" height="25"/></g><path d="M55 55h530M55 385h530" stroke="#b5c9d8" stroke-width="9" fill="none"/></g>
  <g class="plan-layer" data-plan-layer="iiee"><path class="plan-line" stroke="#f0c765" d="M450 345v-78H320V170H145v-48m175 48h175v-48M320 267H140v75"/><g fill="#f0c765" class="plan-node"><circle cx="145" cy="122" r="10"/><circle cx="495" cy="122" r="10"/><circle cx="140" cy="342" r="10"/><rect x="437" y="332" width="26" height="26"/></g></g>
  <g class="plan-layer" data-plan-layer="iiss"><path class="plan-line" stroke="#76bdf1" d="M90 385v-72h95v-60h350v92"/><g class="plan-node" fill="#76bdf1"><circle cx="90" cy="345" r="9"/><circle cx="185" cy="345" r="9"/><circle cx="535" cy="345" r="9"/></g></g>
  <g class="plan-layer" data-plan-layer="iimm"><path d="M260 100h120v42H260zM298 142v55H125v23h355v-23H342v-55" fill="#85d8bd" fill-opacity=".6" stroke="#85d8bd" stroke-width="4"/><path d="M125 192v35m355-35v35M280 92v59m20-59v59m20-59v59m20-59v59m20-59v59" stroke="#85d8bd" stroke-width="3"/></g>
</svg><div class="plan-caption"><span>Planta conceptual · Demostración</span><span>Vista por disciplinas</span></div></div>
<?php endif; ?>
</div>
