-- ============================================================
-- ChecaTurno · Modelo relacional REVISADO (referencia) · v0.1
-- Compatible con MySQL 8.0.16+ y MariaDB 10.5+ (CHECK aplicados).
-- Charset utf8mb4 · InnoDB.
--
-- DOCUMENTO DE REFERENCIA: el esquema real se crea con migraciones
-- de Laravel. No contiene CREATE DATABASE ni datos de usuarios.
-- Instantes (DATETIME) en UTC; la zona de la empresa se aplica al presentar.
-- Cambios respecto al original: ver docs/03-datos/modelo-datos-revisado.md
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- Seguridad y organización ----------

CREATE TABLE `roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL COMMENT 'ADMIN | SUPERVISOR | EMPLOYEE',
  `description` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_roles_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `departments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_departments_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `positions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_positions_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Empleados y usuarios ----------

CREATE TABLE `employees` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_code` VARCHAR(30) NOT NULL COMMENT 'Número de empleado; inmutable si hay checadas',
  `first_name` VARCHAR(100) NOT NULL,
  `last_name` VARCHAR(100) NOT NULL,
  `second_last_name` VARCHAR(100) NULL,
  `contact_email` VARCHAR(150) NULL COMMENT 'Contacto opcional; el correo de acceso vive en users',
  `phone` VARCHAR(30) NULL,
  `department_id` BIGINT UNSIGNED NULL,
  `position_id` BIGINT UNSIGNED NULL,
  `supervisor_id` BIGINT UNSIGNED NULL COMMENT 'Empleado supervisor (autorreferencia)',
  `hire_date` DATE NOT NULL,
  `termination_date` DATE NULL,
  `status` ENUM('ACTIVE','INACTIVE','TERMINATED') NOT NULL DEFAULT 'ACTIVE',
  `nip_hash` VARCHAR(255) NOT NULL COMMENT 'Hash del NIP; nunca texto plano',
  `nip_changed_at` DATETIME NULL,
  `nip_must_change` TINYINT(1) NOT NULL DEFAULT 1,
  `failed_nip_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `nip_locked_until` DATETIME NULL COMMENT 'UTC',
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_employees_code` (`employee_code`),
  KEY `ix_employees_status_name` (`status`,`last_name`,`first_name`),
  KEY `ix_employees_department` (`department_id`),
  KEY `ix_employees_position` (`position_id`),
  KEY `ix_employees_supervisor` (`supervisor_id`),
  CONSTRAINT `fk_employees_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_employees_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_employees_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_employees_termination` CHECK (`termination_date` IS NULL OR `termination_date` >= `hire_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NULL COMMENT 'Nulo para administradores sin ficha',
  `role_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL,
  `email_verified_at` TIMESTAMP NULL,
  `remember_token` VARCHAR(100) NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`),
  UNIQUE KEY `uk_users_employee` (`employee_id`),
  KEY `ix_users_role_active` (`role_id`,`is_active`),
  CONSTRAINT `fk_users_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- (Laravel además crea: password_reset_tokens, sessions, cache, jobs, failed_jobs)

-- ---------- Horarios ----------

CREATE TABLE `work_schedules` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `late_tolerance_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_work_schedules_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `work_schedule_days` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `schedule_id` BIGINT UNSIGNED NOT NULL,
  `iso_weekday` TINYINT UNSIGNED NOT NULL COMMENT '1 lunes ... 7 domingo',
  `start_time` TIME NOT NULL COMMENT 'Hora local',
  `end_time` TIME NOT NULL COMMENT 'Hora local; menor que start_time = termina al día siguiente',
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_schedule_day` (`schedule_id`,`iso_weekday`),
  CONSTRAINT `fk_schedule_days_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `work_schedules` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `chk_schedule_weekday` CHECK (`iso_weekday` BETWEEN 1 AND 7),
  CONSTRAINT `chk_schedule_times` CHECK (`start_time` <> `end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `employee_schedule_assignments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `schedule_id` BIGINT UNSIGNED NOT NULL,
  `effective_from` DATE NOT NULL,
  `effective_to` DATE NULL,
  `assigned_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `ix_assignment_employee_dates` (`employee_id`,`effective_from`,`effective_to`),
  KEY `ix_assignment_schedule` (`schedule_id`),
  CONSTRAINT `fk_assignment_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_assignment_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `work_schedules` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_assignment_user` FOREIGN KEY (`assigned_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_assignment_dates` CHECK (`effective_to` IS NULL OR `effective_to` >= `effective_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `holidays` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `holiday_date` DATE NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `is_paid` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_holidays_date` (`holiday_date`),
  CONSTRAINT `fk_holidays_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Configuración ----------

CREATE TABLE `system_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` VARCHAR(500) NOT NULL,
  `value_type` ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
  `description` VARCHAR(255) NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_settings_key` (`setting_key`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Computadoras autorizadas ----------

CREATE TABLE `authorized_devices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_uuid` CHAR(36) NOT NULL COMMENT 'Identificador interno; NO es secreto ni credencial',
  `name` VARCHAR(100) NOT NULL COMMENT 'Alias visible, p. ej. Recepción',
  `token_hash` CHAR(64) NULL COMMENT 'SHA-256 del token de la cookie; nulo mientras no esté activada',
  `status` ENUM('PENDING','ACTIVE','DISABLED','REVOKED') NOT NULL DEFAULT 'PENDING',
  `activated_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `last_ip` VARCHAR(45) NULL,
  `user_agent_summary` VARCHAR(255) NULL COMMENT 'Navegador y sistema, resumido',
  `disabled_at` DATETIME NULL,
  `disabled_by_user_id` BIGINT UNSIGNED NULL,
  `revoked_at` DATETIME NULL,
  `revoked_by_user_id` BIGINT UNSIGNED NULL,
  `revocation_reason` VARCHAR(255) NULL,
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_devices_uuid` (`device_uuid`),
  UNIQUE KEY `uk_devices_token_hash` (`token_hash`),
  KEY `ix_devices_status` (`status`),
  CONSTRAINT `fk_devices_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_devices_disabled_by` FOREIGN KEY (`disabled_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_devices_revoked_by` FOREIGN KEY (`revoked_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `device_activation_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id` BIGINT UNSIGNED NOT NULL COMMENT 'Registro de equipo que este código activará',
  `code_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 del código; el código se muestra una sola vez al crearlo',
  `purpose` ENUM('ACTIVATION','REAUTHORIZATION') NOT NULL DEFAULT 'ACTIVATION',
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `failed_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_activation_code_hash` (`code_hash`),
  KEY `ix_activation_device` (`device_id`,`expires_at`),
  CONSTRAINT `fk_activation_device` FOREIGN KEY (`device_id`) REFERENCES `authorized_devices` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_activation_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Asistencia (checadas inmutables) ----------

CREATE TABLE `attendance_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `device_id` BIGINT UNSIGNED NULL COMMENT 'Nulo si source = ADMIN_CORRECTION',
  `event_type` ENUM('ENTRY','MEAL_START','MEAL_END','EXIT') NOT NULL,
  `recorded_at` DATETIME NOT NULL COMMENT 'UTC generado por el servidor',
  `local_work_date` DATE NOT NULL COMMENT 'Fecha laboral (día de la entrada) en zona de la empresa',
  `sequence_no` SMALLINT UNSIGNED NOT NULL COMMENT 'Consecutivo por empleado y fecha laboral, incluye anuladas',
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'America/Mexico_City',
  `source` ENUM('KIOSK','ADMIN_CORRECTION') NOT NULL DEFAULT 'KIOSK',
  `client_request_id` CHAR(36) NULL COMMENT 'Evita doble envío del formulario',
  `ip_address` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_attendance_sequence` (`employee_id`,`local_work_date`,`sequence_no`),
  UNIQUE KEY `uk_attendance_request` (`employee_id`,`client_request_id`),
  KEY `ix_attendance_date_event` (`local_work_date`,`event_type`),
  KEY `ix_attendance_device_date` (`device_id`,`recorded_at`),
  CONSTRAINT `fk_attendance_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_attendance_device` FOREIGN KEY (`device_id`) REFERENCES `authorized_devices` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attendance_corrections` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `work_date` DATE NOT NULL,
  `attendance_record_id` BIGINT UNSIGNED NULL COMMENT 'Checada objetivo; nulo en MANUAL_ENTRY',
  `resulting_record_id` BIGINT UNSIGNED NULL COMMENT 'Checada creada por REPLACEMENT o MANUAL_ENTRY',
  `correction_type` ENUM('VOID','REPLACEMENT','MANUAL_ENTRY','ANNOTATION') NOT NULL,
  `reason` VARCHAR(500) NOT NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `approved_by_user_id` BIGINT UNSIGNED NULL,
  `approved_at` DATETIME NULL,
  `created_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `ix_corrections_employee_date` (`employee_id`,`work_date`),
  KEY `ix_corrections_record` (`attendance_record_id`),
  CONSTRAINT `fk_corrections_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_corrections_record` FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_corrections_result` FOREIGN KEY (`resulting_record_id`) REFERENCES `attendance_records` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_corrections_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_corrections_approved_by` FOREIGN KEY (`approved_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Vacaciones y permisos ----------

CREATE TABLE `vacation_balances` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `period_year` SMALLINT UNSIGNED NOT NULL,
  `days_available` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_balance_employee_year` (`employee_id`,`period_year`),
  CONSTRAINT `fk_balance_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_balance_user` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_balance_nonnegative` CHECK (`days_available` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vacation_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `requested_days` DECIMAL(6,2) NOT NULL COMMENT 'Calculado por el sistema (días laborales sin festivos)',
  `reason` VARCHAR(500) NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `requested_at` DATETIME NOT NULL,
  `reviewed_by_user_id` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `review_comment` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `ix_vac_requests_employee_status` (`employee_id`,`status`),
  KEY `ix_vac_requests_dates` (`start_date`,`end_date`),
  CONSTRAINT `fk_vac_request_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_vac_request_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_vac_request_dates` CHECK (`end_date` >= `start_date`),
  CONSTRAINT `chk_vac_request_days` CHECK (`requested_days` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vacation_balance_movements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `vacation_balance_id` BIGINT UNSIGNED NOT NULL,
  `vacation_request_id` BIGINT UNSIGNED NULL,
  `movement_type` ENUM('ADMIN_CREDIT','ADMIN_DEBIT','VACATION_USE','REVERSAL') NOT NULL,
  `days_delta` DECIMAL(6,2) NOT NULL COMMENT 'Positivo suma; negativo resta',
  `description` VARCHAR(500) NOT NULL,
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_movement_request_type` (`vacation_request_id`,`movement_type`),
  KEY `ix_movements_employee_date` (`employee_id`,`created_at`),
  KEY `ix_movements_balance` (`vacation_balance_id`),
  CONSTRAINT `fk_movement_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_movement_balance` FOREIGN KEY (`vacation_balance_id`) REFERENCES `vacation_balances` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_movement_request` FOREIGN KEY (`vacation_request_id`) REFERENCES `vacation_requests` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_movement_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `chk_movement_nonzero` CHECK (`days_delta` <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permission_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `permission_type` ENUM('PERSONAL','MEDICAL','UNPAID','OTHER') NOT NULL DEFAULT 'PERSONAL',
  `start_at` DATETIME NOT NULL COMMENT 'UTC',
  `end_at` DATETIME NOT NULL COMMENT 'UTC',
  `reason` VARCHAR(500) NOT NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `requested_at` DATETIME NOT NULL,
  `reviewed_by_user_id` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `review_comment` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `ix_perm_requests_employee_status` (`employee_id`,`status`),
  KEY `ix_perm_requests_dates` (`start_at`,`end_at`),
  CONSTRAINT `fk_perm_request_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_perm_request_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_perm_request_dates` CHECK (`end_at` > `start_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Incidencias ----------

CREATE TABLE `incident_types` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_system_generated` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_incident_types_code` (`code`),
  UNIQUE KEY `uk_incident_types_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attendance_incidents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `incident_type_id` BIGINT UNSIGNED NOT NULL,
  `incident_date` DATE NOT NULL,
  `source` ENUM('SYSTEM','MANUAL') NOT NULL DEFAULT 'SYSTEM',
  `auto_key` VARCHAR(80) NULL COMMENT 'Clave de idempotencia de incidencias automáticas; nulo en manuales',
  `attendance_record_id` BIGINT UNSIGNED NULL,
  `vacation_request_id` BIGINT UNSIGNED NULL,
  `permission_request_id` BIGINT UNSIGNED NULL,
  `description` VARCHAR(1000) NOT NULL,
  `status` ENUM('OPEN','JUSTIFIED','REJECTED','CLOSED') NOT NULL DEFAULT 'OPEN',
  `created_by_user_id` BIGINT UNSIGNED NULL COMMENT 'Nulo cuando la crea el sistema',
  `reviewed_by_user_id` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `review_comment` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_incident_auto` (`employee_id`,`incident_date`,`incident_type_id`,`auto_key`),
  KEY `ix_incidents_employee_date` (`employee_id`,`incident_date`),
  KEY `ix_incidents_status_date` (`status`,`incident_date`),
  CONSTRAINT `fk_incident_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_incident_type` FOREIGN KEY (`incident_type_id`) REFERENCES `incident_types` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_incident_attendance` FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_incident_vacation` FOREIGN KEY (`vacation_request_id`) REFERENCES `vacation_requests` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_incident_permission` FOREIGN KEY (`permission_request_id`) REFERENCES `permission_requests` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_incident_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_incident_reviewed_by` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Nota: para SYSTEM, auto_key = '' (cadena vacía) o el id de la checada, nunca NULL,
-- porque un UNIQUE con NULL permitiría duplicados. En MANUAL, auto_key = NULL.

-- ---------- Seguridad y auditoría ----------

CREATE TABLE `security_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_type` VARCHAR(60) NOT NULL COMMENT 'UNAUTHORIZED_DEVICE, REVOKED_DEVICE_USED, NIP_FAILED, NIP_LOCKED, ACTIVATION_FAILED, LOGIN_FAILED, CLOCK_DRIFT',
  `device_id` BIGINT UNSIGNED NULL,
  `employee_id` BIGINT UNSIGNED NULL,
  `user_id` BIGINT UNSIGNED NULL,
  `ip_address` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `details` VARCHAR(500) NULL COMMENT 'Nunca credenciales ni NIP',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_security_type_date` (`event_type`,`created_at`),
  KEY `ix_security_device` (`device_id`,`created_at`),
  KEY `ix_security_ip` (`ip_address`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(100) NULL,
  `entity_id` BIGINT UNSIGNED NULL,
  `description` VARCHAR(1000) NULL,
  `old_values` JSON NULL,
  `new_values` JSON NULL,
  `ip_address` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_audit_user_date` (`user_id`,`created_at`),
  KEY `ix_audit_entity` (`entity_type`,`entity_id`),
  KEY `ix_audit_action_date` (`action`,`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Datos iniciales ----------

INSERT INTO `roles` (`name`,`description`) VALUES
  ('ADMIN','Administrador: control total'),
  ('SUPERVISOR','Supervisor: supervisión y autorizaciones de su equipo'),
  ('EMPLOYEE','Empleado: funciones personales y checador');

INSERT INTO `system_settings` (`setting_key`,`setting_value`,`value_type`,`description`) VALUES
  ('system_name','ChecaTurno','string','Nombre del sistema'),
  ('company_name','Bella Qeen','string','Se muestra en el reloj checador'),
  ('company_location','México','string','Se muestra en el reloj checador'),
  ('timezone','America/Mexico_City','string','Zona horaria de la empresa'),
  ('meal_break_enabled','0','bool','0 = solo entrada y salida; 1 = habilita comida'),
  ('late_tolerance_default_minutes','10','int','Tolerancia propuesta al crear horarios'),
  ('min_minutes_between_punches','5','int','Intervalo mínimo entre checadas del mismo empleado'),
  ('max_open_shift_hours','16','int','Una jornada abierta más antigua se cierra como omitida'),
  ('nip_length','6','int','Longitud del NIP'),
  ('nip_max_failed_attempts','5','int','Intentos antes de bloquear'),
  ('nip_lock_minutes','5','int','Duración del bloqueo'),
  ('activation_code_minutes','15','int','Vigencia del código de activación'),
  ('device_ip_restriction_enabled','0','bool','Restricción opcional por IP'),
  ('device_allowed_ips','[]','json','Lista de IP o rangos permitidos');

INSERT INTO `incident_types` (`code`,`name`,`description`,`is_system_generated`) VALUES
  ('LATE','Retardo','Entrada posterior a la hora de entrada más la tolerancia',1),
  ('ABSENCE','Falta','Día laboral sin asistencia válida, sin vacaciones, permiso ni festivo',1),
  ('MISSING_PUNCH','Checada omitida','Falta la entrada o la salida de una jornada',1),
  ('EARLY_EXIT','Salida anticipada','Salida antes de la hora de salida del horario',1),
  ('OPEN_SHIFT_CLOSED','Jornada abierta cerrada','Entrada sin salida que excedió el máximo permitido',1),
  ('HOLIDAY_WORKED','Trabajó en día festivo','Checada en día festivo; se marca para revisión de prenómina',1),
  ('REST_DAY_WORKED','Trabajó en día de descanso','Checada en día no laboral de su horario; se marca para revisión',1),
  ('OTHER','Otra incidencia','Incidencia capturada manualmente',0);

SET FOREIGN_KEY_CHECKS = 1;
