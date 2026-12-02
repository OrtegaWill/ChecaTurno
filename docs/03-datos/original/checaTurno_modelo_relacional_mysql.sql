-- ============================================================
-- Sistema de asistencia checaTurno
-- Modelo relacional para MySQL 8.0+ (Hostinger)
-- Charset: utf8mb4 | Motor: InnoDB
--
-- IMPORTANTE:
-- 1) Este script crea la base de datos checaTurno y selecciona su uso.
-- 2) Si el usuario MySQL de Hostinger no tiene permiso CREATE DATABASE,
--    cree primero "checaTurno" desde hPanel > Bases de datos MySQL,
--    quite las sentencias CREATE DATABASE / USE y ejecute el resto
--    dentro de esa base de datos.
-- 3) Las horas de asistencia se guardan en UTC. Laravel debe generar
--    recorded_at en el servidor y convertir a la zona local al mostrar.
-- 4) Las reglas de secuencia de checadas y los flujos de aprobación
--    deben validarse también desde la capa de aplicación Laravel.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `checaTurno`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `checaTurno`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- Catálogos de seguridad y organización
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_roles_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `departments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_departments_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `positions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_positions_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Empleados y usuarios del sistema
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `employees` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_code` VARCHAR(30) NOT NULL,
  `first_name` VARCHAR(100) NOT NULL,
  `last_name` VARCHAR(100) NOT NULL,
  `second_last_name` VARCHAR(100) NULL,
  `email` VARCHAR(150) NULL,
  `phone` VARCHAR(30) NULL,
  `department_id` BIGINT UNSIGNED NULL,
  `position_id` BIGINT UNSIGNED NULL,
  `hire_date` DATE NOT NULL,
  `termination_date` DATE NULL,
  `status` ENUM('ACTIVE','INACTIVE','TERMINATED') NOT NULL DEFAULT 'ACTIVE',
  `nip_hash` VARCHAR(255) NOT NULL COMMENT 'Hash seguro del NIP; nunca almacenar el NIP en texto plano',
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_employees_code` (`employee_code`),
  UNIQUE KEY `uk_employees_email` (`email`),
  KEY `ix_employees_status_name` (`status`,`last_name`,`first_name`),
  KEY `ix_employees_department` (`department_id`),
  KEY `ix_employees_position` (`position_id`),
  CONSTRAINT `fk_employees_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_employees_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NULL COMMENT 'Nulo para cuentas administrativas sin ficha de empleado',
  `role_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `email_verified_at` TIMESTAMP NULL,
  `remember_token` VARCHAR(100) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`),
  UNIQUE KEY `uk_users_employee` (`employee_id`),
  KEY `ix_users_role_active` (`role_id`,`is_active`),
  CONSTRAINT `fk_users_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Horarios y asignaciones vigentes por empleado
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `work_schedules` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `late_tolerance_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `working_days` VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5' COMMENT 'ISO: 1 lunes ... 7 domingo',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_work_schedules_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `employee_schedule_assignments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `schedule_id` BIGINT UNSIGNED NOT NULL,
  `effective_from` DATE NOT NULL,
  `effective_to` DATE NULL,
  `assigned_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_schedule_assignment_employee_dates` (`employee_id`,`effective_from`,`effective_to`),
  KEY `ix_schedule_assignment_schedule` (`schedule_id`),
  CONSTRAINT `fk_schedule_assignment_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_schedule_assignment_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `work_schedules` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_schedule_assignment_user` FOREIGN KEY (`assigned_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_schedule_assignment_dates` CHECK (`effective_to` IS NULL OR `effective_to` >= `effective_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- PC única autorizada para realizar checadas
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `device_authorizations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_name` VARCHAR(100) NOT NULL,
  `device_uuid` CHAR(36) NOT NULL,
  `credential_hash` VARCHAR(255) NOT NULL COMMENT 'Hash de token secreto; no guardar token en texto plano',
  `status` ENUM('PENDING','ACTIVE','REVOKED','BLOCKED') NOT NULL DEFAULT 'PENDING',
  `registered_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `revoked_at` DATETIME NULL,
  `revoked_by_user_id` BIGINT UNSIGNED NULL,
  `notes` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_device_uuid` (`device_uuid`),
  KEY `ix_device_status` (`status`),
  CONSTRAINT `fk_device_revoked_by` FOREIGN KEY (`revoked_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Configuración global: comida deshabilitada inicialmente
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `system_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` VARCHAR(500) NOT NULL,
  `description` VARCHAR(255) NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_system_settings_key` (`setting_key`),
  CONSTRAINT `fk_settings_updated_by` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Días festivos
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `holidays` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `holiday_date` DATE NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `is_paid` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_holidays_date` (`holiday_date`),
  CONSTRAINT `fk_holidays_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Eventos originales de asistencia
-- ENTRY / EXIT son los únicos habilitados al inicio.
-- MEAL_START / MEAL_END quedan preparados para una futura activación.
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `attendance_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `device_authorization_id` BIGINT UNSIGNED NOT NULL,
  `event_type` ENUM('ENTRY','MEAL_START','MEAL_END','EXIT') NOT NULL,
  `recorded_at` DATETIME NOT NULL COMMENT 'UTC generado exclusivamente por el backend',
  `local_work_date` DATE NOT NULL COMMENT 'Fecha laboral calculada por backend en zona horaria configurada',
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'America/Mexico_City',
  `source` ENUM('KIOSK','ADMIN_CORRECTION') NOT NULL DEFAULT 'KIOSK',
  `ip_address` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_attendance_employee_date` (`employee_id`,`local_work_date`,`recorded_at`),
  KEY `ix_attendance_date_event` (`local_work_date`,`event_type`),
  KEY `ix_attendance_device_date` (`device_authorization_id`,`recorded_at`),
  CONSTRAINT `fk_attendance_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_attendance_device` FOREIGN KEY (`device_authorization_id`) REFERENCES `device_authorizations` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Solicitudes y aprobaciones de vacaciones
-- El saldo se captura/actualiza manualmente por administración.
-- Los movimientos conservan la trazabilidad del saldo.
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `vacation_balances` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `period_year` SMALLINT UNSIGNED NOT NULL,
  `days_available` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_vacation_balance_employee_year` (`employee_id`,`period_year`),
  CONSTRAINT `fk_vacation_balance_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_vacation_balance_user` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_vacation_balance_nonnegative` CHECK (`days_available` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vacation_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `requested_days` DECIMAL(6,2) NOT NULL,
  `reason` VARCHAR(500) NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `requested_at` DATETIME NOT NULL,
  `reviewed_by_user_id` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `review_comment` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_vacation_requests_employee_status` (`employee_id`,`status`),
  KEY `ix_vacation_requests_dates` (`start_date`,`end_date`),
  CONSTRAINT `fk_vacation_request_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_vacation_request_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_vacation_request_dates` CHECK (`end_date` >= `start_date`),
  CONSTRAINT `chk_vacation_request_days` CHECK (`requested_days` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vacation_balance_movements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `vacation_balance_id` BIGINT UNSIGNED NOT NULL,
  `vacation_request_id` BIGINT UNSIGNED NULL,
  `movement_type` ENUM('ADMIN_CREDIT','ADMIN_DEBIT','VACATION_USE','REVERSAL') NOT NULL,
  `days_delta` DECIMAL(6,2) NOT NULL COMMENT 'Positivo aumenta saldo; negativo disminuye saldo',
  `description` VARCHAR(500) NOT NULL,
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_vacation_movements_employee_date` (`employee_id`,`created_at`),
  KEY `ix_vacation_movements_balance` (`vacation_balance_id`),
  KEY `ix_vacation_movements_request` (`vacation_request_id`),
  CONSTRAINT `fk_vacation_movement_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_vacation_movement_balance` FOREIGN KEY (`vacation_balance_id`) REFERENCES `vacation_balances` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_vacation_movement_request` FOREIGN KEY (`vacation_request_id`) REFERENCES `vacation_requests` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_vacation_movement_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `chk_vacation_movement_nonzero` CHECK (`days_delta` <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Solicitudes de permisos
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `permission_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `permission_type` ENUM('PERSONAL','MEDICAL','UNPAID','OTHER') NOT NULL DEFAULT 'PERSONAL',
  `start_at` DATETIME NOT NULL,
  `end_at` DATETIME NOT NULL,
  `reason` VARCHAR(500) NOT NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `requested_at` DATETIME NOT NULL,
  `reviewed_by_user_id` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `review_comment` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_permission_requests_employee_status` (`employee_id`,`status`),
  KEY `ix_permission_requests_dates` (`start_at`,`end_at`),
  CONSTRAINT `fk_permission_request_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_permission_request_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_permission_request_dates` CHECK (`end_at` > `start_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Incidencias y justificaciones
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `incident_types` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `requires_approval` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_incident_types_code` (`code`),
  UNIQUE KEY `uk_incident_types_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attendance_incidents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `incident_type_id` BIGINT UNSIGNED NOT NULL,
  `incident_date` DATE NOT NULL,
  `attendance_record_id` BIGINT UNSIGNED NULL,
  `vacation_request_id` BIGINT UNSIGNED NULL,
  `permission_request_id` BIGINT UNSIGNED NULL,
  `description` VARCHAR(1000) NOT NULL,
  `status` ENUM('OPEN','JUSTIFIED','REJECTED','CLOSED') NOT NULL DEFAULT 'OPEN',
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `reviewed_by_user_id` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `review_comment` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_incidents_employee_date` (`employee_id`,`incident_date`),
  KEY `ix_incidents_status_date` (`status`,`incident_date`),
  KEY `ix_incidents_type` (`incident_type_id`),
  CONSTRAINT `fk_incident_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_incident_type` FOREIGN KEY (`incident_type_id`) REFERENCES `incident_types` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_incident_attendance` FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_incident_vacation_request` FOREIGN KEY (`vacation_request_id`) REFERENCES `vacation_requests` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_incident_permission_request` FOREIGN KEY (`permission_request_id`) REFERENCES `permission_requests` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_incident_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_incident_reviewed_by` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Correcciones: nunca modificar ni borrar la checada original.
-- La corrección queda registrada como evento de auditoría.
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `attendance_corrections` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `attendance_record_id` BIGINT UNSIGNED NOT NULL,
  `correction_type` ENUM('VOID','REPLACEMENT','ANNOTATION') NOT NULL,
  `replacement_event_type` ENUM('ENTRY','MEAL_START','MEAL_END','EXIT') NULL,
  `replacement_recorded_at` DATETIME NULL COMMENT 'UTC; solo para evento sustituto',
  `reason` VARCHAR(500) NOT NULL,
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `approved_by_user_id` BIGINT UNSIGNED NULL,
  `approved_at` DATETIME NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_attendance_corrections_record` (`attendance_record_id`),
  CONSTRAINT `fk_attendance_correction_record` FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_attendance_correction_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_attendance_correction_approved_by` FOREIGN KEY (`approved_by_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Auditoría general
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `audit_logs` (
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

-- ------------------------------------------------------------
-- Datos iniciales indispensables
-- ------------------------------------------------------------

INSERT INTO `roles` (`name`,`description`) VALUES
  ('ADMIN','Administrador con acceso completo'),
  ('SUPERVISOR','Supervisor que revisa y autoriza solicitudes'),
  ('EMPLOYEE','Empleado con acceso a sus solicitudes y consultas')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT INTO `system_settings` (`setting_key`,`setting_value`,`description`) VALUES
  ('enable_meal_break','0','0 = solo entrada y salida; 1 = habilita salida y regreso de comida'),
  ('timezone','America/Mexico_City','Zona horaria usada para presentar y calcular fechas laborales'),
  ('attendance_mode','ENTRY_EXIT','Modo inicial de dos eventos diarios; modo futuro ENTRY_MEAL_EXIT')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT INTO `incident_types` (`code`,`name`,`description`,`requires_approval`) VALUES
  ('ABSENCE','Falta','Ausencia de asistencia en un día laboral',1),
  ('LATE','Retardo','Entrada posterior al horario más tolerancia',0),
  ('MISSING_PUNCH','Checada omitida','Falta de entrada o salida',1),
  ('JUSTIFICATION','Justificación','Justificación de una incidencia',1),
  ('OTHER','Otra incidencia','Incidencia capturada por administración',1)
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- FIN DEL SCRIPT
--
-- Notas de implementación Laravel:
-- - Crear la primera cuenta ADMIN de forma segura desde un seeder
--   o comando Artisan; no insertar contraseñas por defecto aquí.
-- - Guardar nip_hash con Hash::make() y validarlo con Hash::check().
-- - El token del dispositivo debe ser aleatorio, secreto, revocable;
--   guardar solo su hash y enviarlo mediante cookie segura HttpOnly.
-- - Para cada empleado/día, validar la secuencia de eventos dentro de
--   una transacción con bloqueo de fila (SELECT ... FOR UPDATE).
-- - Sin horas extra: no crear conceptos, saldos ni cálculos de overtime.
-- - Reporte semanal: consulta calculada desde asistencias, horarios,
--   incidencias, vacaciones y permisos; no requiere tabla de reportes.
-- ============================================================
