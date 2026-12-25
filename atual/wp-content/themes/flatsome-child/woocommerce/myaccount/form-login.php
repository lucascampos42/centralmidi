<?php
/**
 * Formulário de Login / Cadastro - Central MIDI
 * Substitui o template legado com visual moderno, seguro e com suporte total aos modos Escuro e Claro.
 *
 * @package CentralMidi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_before_customer_login_form' );
$enable_registration = ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) );
?>

<div class="cm-auth-card">
	<?php if ( $enable_registration ) : ?>
		<fieldset class="cm-abas">
			<legend class="screen-reader-text">Entrar ou criar conta</legend>
			<label><input type="radio" name="cm_aba" id="cm-aba-entrar" <?php checked( ! isset( $_POST['register'] ) ); ?>>Entrar</label>
			<label><input type="radio" name="cm_aba" id="cm-aba-criar" <?php checked( isset( $_POST['register'] ) ); ?>>Criar conta</label>
		</fieldset>
	<?php endif; ?>

		<div class="cm-login-card">
			<form class="woocommerce-form woocommerce-form-login login cm-auth-form" method="post" novalidate>
				<?php do_action( 'woocommerce_login_form_start' ); ?>

				<div class="cm-form-field">
					<label for="username"><?php esc_html_e( 'Usuário ou e-mail', 'central-midi' ); ?> <span class="required">*</span></label>
					<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) && is_string( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; ?>" required />
				</div>

				<div class="cm-form-field">
					<div class="cm-field-header-row">
						<label for="password"><?php esc_html_e( 'Senha', 'central-midi' ); ?> <span class="required">*</span></label>
						<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>" class="cm-forgot-password-link">Esqueceu a senha?</a>
					</div>
					<input class="woocommerce-Input woocommerce-Input--text input-text" type="password" name="password" id="password" autocomplete="current-password" required />
				</div>

				<?php do_action( 'woocommerce_login_form' ); ?>

				<div class="cm-auth-form-options">
					<label class="cm-checkbox-label">
						<input class="woocommerce-form__input woocommerce-form__input-checkbox" name="rememberme" type="checkbox" id="rememberme" value="forever" />
						<span>Lembrar de mim</span>
					</label>
				</div>

				<div class="cm-auth-form-actions">
					<?php wp_nonce_field( 'woocommerce-login', 'woocommerce-login-nonce' ); ?>
					<button type="submit" class="woocommerce-form-login__submit" name="login" value="Acessar">
						Entrar
					</button>
				</div>

				<?php do_action( 'woocommerce_login_form_end' ); ?>
			</form>
		</div>

		<?php if ( $enable_registration ) : ?>
		<div class="cm-register-card">
			<form method="post" class="woocommerce-form woocommerce-form-register register cm-auth-form" <?php do_action( 'woocommerce_register_form_tag' ); ?>>
				<?php do_action( 'woocommerce_register_form_start' ); ?>

				<?php if ( 'no' === get_option( 'woocommerce_registration_generate_username' ) ) : ?>
					<div class="cm-form-field">
						<label for="reg_username"><?php esc_html_e( 'Nome de usuário', 'central-midi' ); ?> <span class="required">*</span></label>
						<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="reg_username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; ?>" required />
					</div>
				<?php endif; ?>

				<div class="cm-form-field">
					<label for="reg_email"><?php esc_html_e( 'Endereço de e-mail', 'central-midi' ); ?> <span class="required">*</span></label>
					<input type="email" class="woocommerce-Input woocommerce-Input--text input-text" name="email" id="reg_email" autocomplete="email" value="<?php echo ( ! empty( $_POST['email'] ) ) ? esc_attr( wp_unslash( $_POST['email'] ) ) : ''; ?>" required />
				</div>

				<?php if ( 'no' === get_option( 'woocommerce_registration_generate_password' ) ) : ?>
					<div class="cm-form-field">
						<label for="reg_password"><?php esc_html_e( 'Senha', 'central-midi' ); ?> <span class="required">*</span></label>
						<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="password" id="reg_password" autocomplete="new-password" required />
					</div>
				<?php else : ?>
					<p class="cm-register-notice">
						<span>Um link de confirmação para definir a sua senha será enviado para o seu e-mail.</span>
					</p>
				<?php endif; ?>

				<?php do_action( 'woocommerce_register_form' ); ?>

				<div class="cm-auth-form-actions">
					<?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
					<button type="submit" class="woocommerce-form-register__submit" name="register" value="Cadastre-se">
						Criar conta
					</button>
				</div>

				<?php do_action( 'woocommerce_register_form_end' ); ?>
			</form>
		</div>
		<?php endif; ?>
</div>

<?php do_action( 'woocommerce_after_customer_login_form' ); ?>
