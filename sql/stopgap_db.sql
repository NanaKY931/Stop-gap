-- ============================================================
-- Stop-gap Healthcare System — Database Schema
-- Version: 1.0
-- ============================================================

CREATE DATABASE IF NOT EXISTS stopgap_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stopgap_db;

-- ============================================================
-- DEPARTMENTS
-- ============================================================
CREATE TABLE departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(10) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    head_user_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- CONDITIONS / DIAGNOSES CATALOG
-- ============================================================
CREATE TABLE conditions_catalog (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(10) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    category VARCHAR(100),
    department_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- ============================================================
-- USERS (Staff)
-- ============================================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    staff_id VARCHAR(20) UNIQUE,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('doctor','nurse','pharmacist','admin') NOT NULL,
    department_id INT DEFAULT NULL,
    phone VARCHAR(20),
    profile_photo VARCHAR(255),
    status ENUM('active','inactive','suspended') DEFAULT 'active',
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- ============================================================
-- PATIENTS
-- ============================================================
CREATE TABLE patients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id VARCHAR(30) NOT NULL UNIQUE COMMENT 'Format: DEPT-CONDITION-###',
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    date_of_birth DATE NOT NULL,
    gender ENUM('male','female','other') NOT NULL,
    blood_type ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-','unknown') DEFAULT 'unknown',
    phone VARCHAR(20),
    email VARCHAR(150),
    address TEXT,
    nationality VARCHAR(80),
    -- Medical background
    allergies TEXT,
    chronic_conditions TEXT,
    current_medications TEXT,
    primary_condition_id INT DEFAULT NULL,
    -- Department
    department_id INT DEFAULT NULL,
    -- Emergency contact
    emergency_contact_name VARCHAR(150),
    emergency_contact_phone VARCHAR(20),
    emergency_contact_relation VARCHAR(80),
    -- Insurance
    insurance_provider VARCHAR(100),
    insurance_id VARCHAR(80),
    insurance_expiry DATE,
    -- System
    registered_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    FOREIGN KEY (primary_condition_id) REFERENCES conditions_catalog(id) ON DELETE SET NULL,
    FOREIGN KEY (registered_by) REFERENCES users(id)
);

-- Counter table for patient ID generation
CREATE TABLE patient_id_counter (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dept_code VARCHAR(10) NOT NULL,
    condition_code VARCHAR(10) NOT NULL,
    counter INT DEFAULT 0,
    UNIQUE KEY unique_combo (dept_code, condition_code)
);

-- ============================================================
-- MEDICAL RECORDS
-- ============================================================
CREATE TABLE medical_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    record_ref VARCHAR(30) UNIQUE,
    patient_id INT NOT NULL,
    created_by INT NOT NULL COMMENT 'Doctor ID',
    title VARCHAR(200) NOT NULL,
    visit_type ENUM('outpatient','inpatient','emergency','follow_up','teleconsult') DEFAULT 'outpatient',
    visit_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    chief_complaint TEXT,
    diagnosis TEXT,
    diagnosis_code VARCHAR(20) COMMENT 'ICD-10 code',
    treatment_notes TEXT,
    -- Vitals stored as JSON
    vitals JSON COMMENT '{"bp":"120/80","temp":"37.0","pulse":"72","spo2":"98%","weight":"70kg","height":"175cm"}',
    follow_up_date DATE,
    follow_up_notes TEXT,
    status ENUM('draft','finalized','transferred','archived') DEFAULT 'draft',
    is_confidential TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- Record attachments
CREATE TABLE record_attachments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    record_id INT NOT NULL,
    file_name VARCHAR(255),
    file_path VARCHAR(500),
    file_type VARCHAR(50),
    file_size INT,
    uploaded_by INT,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
);

-- ============================================================
-- RECORD TRANSFERS (Audit Trail)
-- ============================================================
CREATE TABLE record_transfers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    record_id INT NOT NULL,
    from_user_id INT NOT NULL,
    to_user_id INT NOT NULL,
    to_department_id INT DEFAULT NULL,
    transfer_notes TEXT,
    priority ENUM('routine','urgent','critical') DEFAULT 'routine',
    status ENUM('pending','acknowledged','completed','rejected') DEFAULT 'pending',
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    rejection_reason TEXT,
    FOREIGN KEY (record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
    FOREIGN KEY (from_user_id) REFERENCES users(id),
    FOREIGN KEY (to_user_id) REFERENCES users(id),
    FOREIGN KEY (to_department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- ============================================================
-- PRESCRIPTIONS
-- ============================================================
CREATE TABLE prescriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    prescription_ref VARCHAR(30) UNIQUE,
    patient_id INT NOT NULL,
    record_id INT DEFAULT NULL,
    prescribed_by INT NOT NULL COMMENT 'Doctor ID',
    forwarded_to INT DEFAULT NULL COMMENT 'Pharmacist ID',
    forwarded_at TIMESTAMP NULL,
    status ENUM('draft','forwarded','acknowledged','fulfilled','partially_fulfilled','cancelled') DEFAULT 'draft',
    notes TEXT,
    valid_until DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (record_id) REFERENCES medical_records(id) ON DELETE SET NULL,
    FOREIGN KEY (prescribed_by) REFERENCES users(id),
    FOREIGN KEY (forwarded_to) REFERENCES users(id)
);

-- Prescription line items
CREATE TABLE prescription_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    prescription_id INT NOT NULL,
    medication_name VARCHAR(150) NOT NULL,
    generic_name VARCHAR(150),
    dosage VARCHAR(100),
    frequency VARCHAR(100),
    duration VARCHAR(100),
    quantity INT DEFAULT 1,
    unit VARCHAR(50),
    instructions TEXT,
    status ENUM('pending','dispensed','partially_dispensed','unavailable') DEFAULT 'pending',
    dispensed_quantity INT DEFAULT 0,
    dispensed_by INT DEFAULT NULL,
    dispensed_at TIMESTAMP NULL,
    FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE,
    FOREIGN KEY (dispensed_by) REFERENCES users(id)
);

-- Pharmacist notifications for incoming prescriptions
CREATE TABLE prescription_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    prescription_id INT NOT NULL,
    notified_user_id INT NOT NULL COMMENT 'Pharmacist',
    message TEXT,
    is_read TINYINT(1) DEFAULT 0,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE,
    FOREIGN KEY (notified_user_id) REFERENCES users(id)
);

-- ============================================================
-- PHARMACY INVENTORY
-- ============================================================
CREATE TABLE inventory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    medication_name VARCHAR(150) NOT NULL,
    generic_name VARCHAR(150),
    category VARCHAR(100),
    form ENUM('tablet','capsule','syrup','injection','cream','drops','inhaler','other') DEFAULT 'tablet',
    unit VARCHAR(50) DEFAULT 'units',
    quantity_in_stock INT DEFAULT 0,
    reorder_level INT DEFAULT 10,
    unit_cost DECIMAL(10,2) DEFAULT 0.00,
    selling_price DECIMAL(10,2) DEFAULT 0.00,
    supplier VARCHAR(150),
    batch_number VARCHAR(80),
    expiry_date DATE,
    requires_prescription TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE inventory_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    inventory_id INT NOT NULL,
    transaction_type ENUM('purchase','dispensed','adjustment','return','expired') NOT NULL,
    quantity INT NOT NULL,
    unit_cost DECIMAL(10,2) DEFAULT NULL,
    reference_id INT DEFAULT NULL COMMENT 'prescription_items.id or purchase order',
    notes TEXT,
    performed_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE CASCADE,
    FOREIGN KEY (performed_by) REFERENCES users(id)
);

-- ============================================================
-- BILLING & INVOICING
-- ============================================================
CREATE TABLE invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_ref VARCHAR(30) UNIQUE,
    patient_id INT NOT NULL,
    created_by INT NOT NULL,
    subtotal DECIMAL(12,2) DEFAULT 0.00,
    discount DECIMAL(12,2) DEFAULT 0.00,
    tax DECIMAL(12,2) DEFAULT 0.00,
    total_amount DECIMAL(12,2) DEFAULT 0.00,
    amount_paid DECIMAL(12,2) DEFAULT 0.00,
    balance_due DECIMAL(12,2) DEFAULT 0.00,
    status ENUM('draft','issued','paid','partially_paid','overdue','waived','cancelled') DEFAULT 'draft',
    due_date DATE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE invoice_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT NOT NULL,
    item_type ENUM('consultation','procedure','prescription','lab','imaging','accommodation','other') NOT NULL,
    description VARCHAR(255),
    quantity INT DEFAULT 1,
    unit_price DECIMAL(10,2) DEFAULT 0.00,
    amount DECIMAL(10,2) DEFAULT 0.00,
    reference_id INT DEFAULT NULL COMMENT 'Links to prescription_id or record_id',
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
);

-- ============================================================
-- PAYMENTS
-- ============================================================
CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    payment_ref VARCHAR(30) UNIQUE,
    invoice_id INT NOT NULL,
    patient_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_method ENUM('cash','insurance','mobile_money','bank_transfer','card','waived') NOT NULL,
    transaction_reference VARCHAR(150),
    insurance_claim_id VARCHAR(100),
    recorded_by INT NOT NULL,
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes TEXT,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id),
    FOREIGN KEY (patient_id) REFERENCES patients(id),
    FOREIGN KEY (recorded_by) REFERENCES users(id)
);

-- ============================================================
-- STAFF PAYROLL
-- ============================================================
CREATE TABLE payroll (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    pay_period_month TINYINT NOT NULL COMMENT '1-12',
    pay_period_year YEAR NOT NULL,
    base_salary DECIMAL(12,2) DEFAULT 0.00,
    allowances DECIMAL(12,2) DEFAULT 0.00,
    allowance_notes TEXT,
    deductions DECIMAL(12,2) DEFAULT 0.00,
    deduction_notes TEXT,
    tax DECIMAL(12,2) DEFAULT 0.00,
    net_salary DECIMAL(12,2) DEFAULT 0.00,
    status ENUM('pending','approved','paid') DEFAULT 'pending',
    approved_by INT DEFAULT NULL,
    paid_at TIMESTAMP NULL,
    payment_method ENUM('cash','bank_transfer','mobile_money') DEFAULT 'bank_transfer',
    bank_reference VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_payroll (user_id, pay_period_month, pay_period_year),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (approved_by) REFERENCES users(id)
);

-- ============================================================
-- GENERAL EXPENSES
-- ============================================================
CREATE TABLE expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category ENUM('utilities','supplies','equipment','maintenance','salaries','other') NOT NULL,
    description TEXT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    expense_date DATE NOT NULL,
    vendor VARCHAR(150),
    receipt_ref VARCHAR(100),
    approved_by INT DEFAULT NULL,
    recorded_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (recorded_by) REFERENCES users(id),
    FOREIGN KEY (approved_by) REFERENCES users(id)
);

-- ============================================================
-- ACTIVITY / AUDIT LOG
-- ============================================================
CREATE TABLE activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    action VARCHAR(100),
    entity_type VARCHAR(50),
    entity_id INT,
    description TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ============================================================
-- SEED DATA — Departments
-- ============================================================
INSERT INTO departments (code, name, description) VALUES
('GEN', 'General Medicine', 'General outpatient and primary care'),
('CARD', 'Cardiology', 'Heart and cardiovascular conditions'),
('ORTH', 'Orthopedics', 'Bone, joint and musculoskeletal conditions'),
('PEDS', 'Pediatrics', 'Care for infants, children and adolescents'),
('OBGYN', 'Obstetrics & Gynecology', 'Women''s reproductive health'),
('NEURO', 'Neurology', 'Brain and nervous system disorders'),
('DERM', 'Dermatology', 'Skin, hair and nail conditions'),
('PSYCH', 'Psychiatry', 'Mental health and behavioral conditions'),
('ONCO', 'Oncology', 'Cancer diagnosis and treatment'),
('EMERG', 'Emergency', 'Acute and emergency care'),
('PHARM', 'Pharmacy', 'Medication dispensing'),
('ADMIN', 'Administration', 'Hospital administration');

-- ============================================================
-- SEED DATA — Conditions
-- ============================================================
INSERT INTO conditions_catalog (code, name, category, department_id) VALUES
('HYP', 'Hypertension', 'Cardiovascular', 2),
('DIA', 'Diabetes Mellitus', 'Endocrine', 1),
('AST', 'Asthma', 'Respiratory', 1),
('FRA', 'Fracture', 'Musculoskeletal', 3),
('MAL', 'Malaria', 'Infectious Disease', 1),
('TYP', 'Typhoid Fever', 'Infectious Disease', 1),
('ANE', 'Anemia', 'Hematology', 1),
('ART', 'Arthritis', 'Musculoskeletal', 3),
('STR', 'Stroke', 'Neurological', 6),
('EPL', 'Epilepsy', 'Neurological', 6),
('ANC', 'Antenatal Care', 'Obstetrics', 5),
('SKN', 'Skin Infection', 'Dermatology', 7),
('DEP', 'Depression', 'Mental Health', 8),
('CAR', 'Cardiac Arrhythmia', 'Cardiovascular', 2),
('TRA', 'Trauma / Injury', 'Emergency', 10),
('GEN', 'General Checkup', 'Preventive', 1);

-- SEED DATA — Admin User (password: Admin@123)
-- Hash generated with: password_hash('Admin@123', PASSWORD_BCRYPT, ['cost' => 12])
INSERT INTO users (staff_id, first_name, last_name, email, password_hash, role, department_id) VALUES
('ADM-001', 'System', 'Administrator', 'admin@stopgap.health', '$2y$12$.m46sOeGyoUJlVIunHtjieuikYeu3PJSxYR4IK1TNR7KInFXbo/xa', 'admin', 12);
