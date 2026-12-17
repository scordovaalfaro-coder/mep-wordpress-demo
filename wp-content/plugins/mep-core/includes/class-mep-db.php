<?php
/**
 * Gestión de almacenamiento privado en MariaDB/MySQL para consultas, suscripciones y límites de tasa.
 * No expone datos mediante CPTs públicos ni show_in_rest.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MEP_DB {

    public const DB_VERSION = '1.0.0';

    public static function submissions_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'mep_submissions';
    }

    public static function rate_limits_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'mep_rate_limits';
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $submissions     = self::submissions_table();
        $rate_limits     = self::rate_limits_table();

        $sql_submissions = "CREATE TABLE {$submissions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            request_id char(36) NOT NULL,
            submission_type varchar(20) NOT NULL,
            payload_hash char(64) NOT NULL,
            name varchar(100) DEFAULT NULL,
            email varchar(254) NOT NULL,
            phone varchar(30) DEFAULT NULL,
            service_slug varchar(32) DEFAULT NULL,
            message text DEFAULT NULL,
            privacy_consent tinyint(1) unsigned NOT NULL DEFAULT 0,
            marketing_consent tinyint(1) unsigned NOT NULL DEFAULT 0,
            consent_version varchar(64) NOT NULL,
            consent_source varchar(64) NOT NULL,
            consent_timestamp datetime NOT NULL,
            persistence_status varchar(32) NOT NULL DEFAULT 'saved',
            delivery_mode varchar(16) NOT NULL DEFAULT 'local',
            delivery_status varchar(32) NOT NULL DEFAULT 'notification_pending',
            provider_reference varchar(191) DEFAULT NULL,
            delivery_attempts smallint(5) unsigned NOT NULL DEFAULT 0,
            last_error text DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_request_id (request_id),
            KEY idx_type_email (submission_type, email(191)),
            KEY idx_delivery_status (delivery_status)
        ) {$charset_collate};";

        $sql_rates = "CREATE TABLE {$rate_limits} (
            rate_key char(64) NOT NULL,
            hit_count int(10) unsigned NOT NULL DEFAULT 1,
            window_expires_at bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (rate_key)
        ) {$charset_collate};";

        dbDelta( $sql_submissions );
        dbDelta( $sql_rates );

        update_option( 'mep_core_db_version', self::DB_VERSION, false );
    }

    public static function maybe_upgrade(): void {
        $installed = get_option( 'mep_core_db_version', '' );
        if ( self::DB_VERSION !== $installed ) {
            self::install();
        }
    }

    public static function get_by_request_id( string $request_id ): ?array {
        global $wpdb;
        $table = self::submissions_table();
        $row   = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$table} WHERE request_id = %s LIMIT 1", $request_id ),
            ARRAY_A
        );
        return is_array( $row ) ? $row : null;
    }

    public static function get_by_id( int $id ): ?array {
        global $wpdb;
        $table = self::submissions_table();
        $row   = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ),
            ARRAY_A
        );
        return is_array( $row ) ? $row : null;
    }

    /**
     * Busca una suscripción existente por email normalizado para evitar duplicar filas en newsletter.
     */
    public static function get_newsletter_by_email( string $email ): ?array {
        global $wpdb;
        $table = self::submissions_table();
        $row   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE submission_type = 'newsletter' AND email = %s ORDER BY id DESC LIMIT 1",
                strtolower( trim( $email ) )
            ),
            ARRAY_A
        );
        return is_array( $row ) ? $row : null;
    }

    public static function insert_submission( array $data ): int {
        global $wpdb;
        $now   = current_time( 'mysql', true );
        $table = self::submissions_table();

        $inserted = $wpdb->insert(
            $table,
            array(
                'request_id'         => $data['request_id'],
                'submission_type'    => $data['submission_type'],
                'payload_hash'       => $data['payload_hash'],
                'name'               => $data['name'] ?? null,
                'email'              => strtolower( trim( (string) $data['email'] ) ),
                'phone'              => $data['phone'] ?? null,
                'service_slug'       => $data['service_slug'] ?? null,
                'message'            => $data['message'] ?? null,
                'privacy_consent'    => ! empty( $data['privacy_consent'] ) ? 1 : 0,
                'marketing_consent'  => ! empty( $data['marketing_consent'] ) ? 1 : 0,
                'consent_version'    => $data['consent_version'],
                'consent_source'     => $data['consent_source'],
                'consent_timestamp'  => $now,
                'persistence_status' => 'saved',
                'delivery_mode'      => $data['delivery_mode'] ?? 'local',
                'delivery_status'    => 'notification_pending',
                'provider_reference' => null,
                'delivery_attempts'  => 0,
                'last_error'         => null,
                'created_at'         => $now,
                'updated_at'         => $now,
            ),
            array(
                '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
                '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s',
                '%s', '%d', '%s', '%s', '%s',
            )
        );

        if ( false === $inserted ) {
            return 0;
        }
        return (int) $wpdb->insert_id;
    }

    public static function update_delivery_result(
        int $id,
        string $delivery_status,
        int $attempts,
        ?string $provider_reference = null,
        ?string $last_error = null
    ): bool {
        global $wpdb;
        $table = self::submissions_table();
        $res   = $wpdb->update(
            $table,
            array(
                'delivery_status'    => $delivery_status,
                'delivery_attempts'  => $attempts,
                'provider_reference' => $provider_reference,
                'last_error'         => $last_error,
                'updated_at'         => current_time( 'mysql', true ),
            ),
            array( 'id' => $id ),
            array( '%s', '%d', '%s', '%s', '%s' ),
            array( '%d' )
        );
        return false !== $res;
    }

    public static function list_submissions( string $type = '', string $status = '', int $limit = 100 ): array {
        global $wpdb;
        $table   = self::submissions_table();
        $where   = array( '1=1' );
        $prepare = array();

        if ( '' !== $type ) {
            $where[]   = 'submission_type = %s';
            $prepare[] = $type;
        }
        if ( '' !== $status ) {
            $where[]   = 'delivery_status = %s';
            $prepare[] = $status;
        }

        $sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';
        $prepare[] = max( 1, min( 500, $limit ) );

        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $prepare ), ARRAY_A );
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Control de frecuencia (rate limiting) por clave hash de IP + endpoint.
     * Devuelve true si la petición está dentro del límite permitido, false si excedió.
     */
    public static function consume_rate_limit( string $bucket_key, int $max_hits, int $window_seconds ): bool {
        global $wpdb;
        $table     = self::rate_limits_table();
        $hash_key  = hash( 'sha256', $bucket_key );
        $now       = time();
        $expires   = $now + max( 10, $window_seconds );

        $existing = $wpdb->get_row(
            $wpdb->prepare( "SELECT hit_count, window_expires_at FROM {$table} WHERE rate_key = %s LIMIT 1", $hash_key ),
            ARRAY_A
        );

        if ( ! is_array( $existing ) || (int) $existing['window_expires_at'] <= $now ) {
            $wpdb->replace(
                $table,
                array(
                    'rate_key'          => $hash_key,
                    'hit_count'         => 1,
                    'window_expires_at' => $expires,
                ),
                array( '%s', '%d', '%d' )
            );
            return true;
        }

        $current_hits = (int) $existing['hit_count'];
        if ( $current_hits >= $max_hits ) {
            return false;
        }

        $wpdb->update(
            $table,
            array( 'hit_count' => $current_hits + 1 ),
            array( 'rate_key' => $hash_key ),
            array( '%d' ),
            array( '%s' )
        );
        return true;
    }

    public static function reset_rate_limits(): void {
        global $wpdb;
        $table = self::rate_limits_table();
        $wpdb->query( "TRUNCATE TABLE {$table}" );
    }
}
