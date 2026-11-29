<?php
namespace MaisBlog\Agenda\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Editor da regra de recorrência do evento: markup do formulário e normalização
 * do que chega no POST (strings numéricas viram int, só as chaves do tipo ficam).
 */
final class EventoRegraCampos {

	private const TIPOS = [
		'unico'   => 'Data única',
		'semanal' => 'Toda semana',
		'mensal'  => 'Todo mês (ex.: última sexta)',
		'avulsas' => 'Datas avulsas',
	];

	private const DIAS = [ 1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo' ];

	private const ORDENS = [ 1 => 'primeira', 2 => 'segunda', 3 => 'terceira', 4 => 'quarta', -1 => 'última' ];

	public const LINHAS_AVULSAS = 10;

	/**
	 * Converte a regra vinda do formulário para o formato do motor de recorrência.
	 *
	 * @param array $bruto Valor de $_POST['agenda']['regra'] (já sem slashes).
	 */
	public static function normalizar( array $bruto ): array {
		$txt  = static fn( $v ): string => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
		$tipo = $txt( $bruto['tipo'] ?? '' );
		$hora = [
			'hora_inicio' => $txt( $bruto['hora_inicio'] ?? '' ),
			'hora_fim'    => $txt( $bruto['hora_fim'] ?? '' ),
		];

		switch ( $tipo ) {
			case 'unico':
				return [ 'tipo' => $tipo, 'data' => $txt( $bruto['data'] ?? '' ) ] + $hora;
			case 'semanal':
				$dias = is_array( $bruto['dias'] ?? null ) ? array_values( array_unique( array_map( 'intval', $bruto['dias'] ) ) ) : [];
				sort( $dias );
				return [ 'tipo' => $tipo, 'dias' => $dias ] + $hora + [ 'de' => $txt( $bruto['de'] ?? '' ), 'ate' => $txt( $bruto['ate'] ?? '' ) ];
			case 'mensal':
				return [
					'tipo'       => $tipo,
					'ordem'      => (int) $txt( $bruto['ordem'] ?? '' ),
					'dia_semana' => (int) $txt( $bruto['dia_semana'] ?? '' ),
				] + $hora + [ 'de' => $txt( $bruto['de'] ?? '' ), 'ate' => $txt( $bruto['ate'] ?? '' ) ];
			case 'avulsas':
				$datas = [];
				foreach ( is_array( $bruto['datas'] ?? null ) ? $bruto['datas'] : [] as $linha ) {
					$linha = is_array( $linha ) ? $linha : [];
					$item  = [
						'data'        => $txt( $linha['data'] ?? '' ),
						'hora_inicio' => $txt( $linha['hora_inicio'] ?? '' ),
						'hora_fim'    => $txt( $linha['hora_fim'] ?? '' ),
					];
					if ( '' !== $item['data'] || '' !== $item['hora_inicio'] || '' !== $item['hora_fim'] ) {
						$datas[] = $item;
					}
				}
				return [ 'tipo' => $tipo, 'datas' => $datas ];
		}
		return [ 'tipo' => $tipo ];
	}

	/** Imprime o editor da regra (valores atuais em $regra). */
	public static function renderizar( array $regra ): void {
		$tipo = (string) ( $regra['tipo'] ?? 'unico' );
		$v    = static fn( string $k ): string => isset( $regra[ $k ] ) && is_scalar( $regra[ $k ] ) ? (string) $regra[ $k ] : '';
		?>
		<fieldset class="agenda-regra">
			<legend><?php esc_html_e( 'Quando acontece', 'agenda-maisblog' ); ?></legend>
			<p>
				<label for="agenda-regra-tipo"><?php esc_html_e( 'Repetição', 'agenda-maisblog' ); ?></label>
				<select id="agenda-regra-tipo" name="agenda[regra][tipo]" data-agenda-tipo>
					<?php foreach ( self::TIPOS as $valor => $rotulo ) : ?>
						<option value="<?php echo esc_attr( $valor ); ?>" <?php selected( $tipo, $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p data-tipos="unico">
				<label for="agenda-regra-data"><?php esc_html_e( 'Data', 'agenda-maisblog' ); ?></label>
				<input type="date" id="agenda-regra-data" name="agenda[regra][data]" value="<?php echo esc_attr( $v( 'data' ) ); ?>">
			</p>

			<p data-tipos="semanal mensal">
				<label for="agenda-regra-de"><?php esc_html_e( 'De', 'agenda-maisblog' ); ?></label>
				<input type="date" id="agenda-regra-de" name="agenda[regra][de]" value="<?php echo esc_attr( $v( 'de' ) ); ?>">
				<label for="agenda-regra-ate"><?php esc_html_e( 'Até (no máximo 12 meses)', 'agenda-maisblog' ); ?></label>
				<input type="date" id="agenda-regra-ate" name="agenda[regra][ate]" value="<?php echo esc_attr( $v( 'ate' ) ); ?>">
			</p>

			<fieldset data-tipos="semanal">
				<legend><?php esc_html_e( 'Dias da semana', 'agenda-maisblog' ); ?></legend>
				<?php
				$dias = isset( $regra['dias'] ) && is_array( $regra['dias'] ) ? array_map( 'intval', $regra['dias'] ) : [];
				foreach ( self::DIAS as $n => $nome ) :
					?>
					<label><input type="checkbox" name="agenda[regra][dias][]" value="<?php echo esc_attr( (string) $n ); ?>" <?php checked( in_array( $n, $dias, true ) ); ?>> <?php echo esc_html( $nome ); ?></label>
				<?php endforeach; ?>
			</fieldset>

			<p data-tipos="mensal">
				<label for="agenda-regra-ordem"><?php esc_html_e( 'Qual', 'agenda-maisblog' ); ?></label>
				<select id="agenda-regra-ordem" name="agenda[regra][ordem]">
					<?php foreach ( self::ORDENS as $n => $nome ) : ?>
						<option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( (int) $v( 'ordem' ), $n ); ?>><?php echo esc_html( $nome ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="agenda-regra-dia-semana"><?php esc_html_e( 'Dia da semana', 'agenda-maisblog' ); ?></label>
				<select id="agenda-regra-dia-semana" name="agenda[regra][dia_semana]">
					<?php foreach ( self::DIAS as $n => $nome ) : ?>
						<option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( (int) $v( 'dia_semana' ), $n ); ?>><?php echo esc_html( $nome ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p data-tipos="unico semanal mensal">
				<label for="agenda-regra-hi"><?php esc_html_e( 'Início', 'agenda-maisblog' ); ?></label>
				<input type="time" id="agenda-regra-hi" name="agenda[regra][hora_inicio]" value="<?php echo esc_attr( $v( 'hora_inicio' ) ); ?>">
				<label for="agenda-regra-hf"><?php esc_html_e( 'Fim', 'agenda-maisblog' ); ?></label>
				<input type="time" id="agenda-regra-hf" name="agenda[regra][hora_fim]" value="<?php echo esc_attr( $v( 'hora_fim' ) ); ?>">
			</p>

			<fieldset data-tipos="avulsas">
				<legend><?php esc_html_e( 'Datas avulsas (até 20; deixe em branco as linhas que não usar)', 'agenda-maisblog' ); ?></legend>
				<?php
				$datas = isset( $regra['datas'] ) && is_array( $regra['datas'] ) ? array_values( $regra['datas'] ) : [];
				for ( $i = 0; $i < self::LINHAS_AVULSAS; $i++ ) :
					$linha = isset( $datas[ $i ] ) && is_array( $datas[ $i ] ) ? $datas[ $i ] : [];
					?>
					<p>
						<label><?php esc_html_e( 'Data', 'agenda-maisblog' ); ?>
							<input type="date" name="agenda[regra][datas][<?php echo esc_attr( (string) $i ); ?>][data]" value="<?php echo esc_attr( (string) ( $linha['data'] ?? '' ) ); ?>"></label>
						<label><?php esc_html_e( 'Início', 'agenda-maisblog' ); ?>
							<input type="time" name="agenda[regra][datas][<?php echo esc_attr( (string) $i ); ?>][hora_inicio]" value="<?php echo esc_attr( (string) ( $linha['hora_inicio'] ?? '' ) ); ?>"></label>
						<label><?php esc_html_e( 'Fim', 'agenda-maisblog' ); ?>
							<input type="time" name="agenda[regra][datas][<?php echo esc_attr( (string) $i ); ?>][hora_fim]" value="<?php echo esc_attr( (string) ( $linha['hora_fim'] ?? '' ) ); ?>"></label>
					</p>
				<?php endfor; ?>
			</fieldset>
		</fieldset>
		<?php
	}
}
