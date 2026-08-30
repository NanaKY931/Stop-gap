<?php
// migrate_wards.php — Phase 7 DB Migration
// Run via CLI ONLY: php migrate_wards.php

// Prevent web access — CLI only
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('This script may only be run from the command line.');
}

require_once __DIR__ . '/config/db.php';

echo "Starting Phase 7 migration...\n";

try {
    $pdo->beginTransaction();

    // 1. Wards Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS wards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT,
            capacity INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Created table 'wards'\n";

    // 2. Beds Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS beds (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ward_id INT NOT NULL,
            bed_number VARCHAR(50) NOT NULL,
            status ENUM('available', 'occupied', 'maintenance') DEFAULT 'available',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (ward_id) REFERENCES wards(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Created table 'beds'\n";

    // 3. Admissions Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            patient_id INT NOT NULL,
            bed_id INT NOT NULL,
            admitted_by INT NOT NULL,
            admission_date DATETIME NOT NULL,
            discharge_date DATETIME NULL,
            status ENUM('admitted', 'discharged') DEFAULT 'admitted',
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
            FOREIGN KEY (bed_id) REFERENCES beds(id) ON DELETE RESTRICT,
            FOREIGN KEY (admitted_by) REFERENCES users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Created table 'admissions'\n";

    // 4. Nurse Shifts Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS nurse_shifts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nurse_id INT NOT NULL,
            ward_id INT NOT NULL,
            shift_date DATE NOT NULL,
            shift_type ENUM('morning', 'evening', 'night') NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (nurse_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (ward_id) REFERENCES wards(id) ON DELETE CASCADE,
            UNIQUE KEY unique_nurse_shift (nurse_id, shift_date, shift_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Created table 'nurse_shifts'\n";

    // 5. Shift Handovers Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS shift_handovers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            shift_id INT NOT NULL,
            patient_id INT NOT NULL,
            vitals_summary JSON,
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (shift_id) REFERENCES nurse_shifts(id) ON DELETE CASCADE,
            FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "Created table 'shift_handovers'\n";

    // Optional: Seed some default wards and beds for testing
    $stmt = $pdo->query("SELECT COUNT(*) FROM wards");
    if ($stmt->fetchColumn() == 0) {
        echo "Seeding default wards and beds...\n";
        
        $wards = [
            ['General Ward A', 10],
            ['General Ward B', 10],
            ['ICU', 5],
            ['Maternity', 8]
        ];

        foreach ($wards as $w) {
            $pdo->prepare("INSERT INTO wards (name, capacity) VALUES (?, ?)")->execute([$w[0], $w[1]]);
            $ward_id = $pdo->lastInsertId();
            
            // Create beds
            $prefix = strtoupper(substr($w[0], 0, 3));
            if ($w[0] === 'ICU') $prefix = 'ICU';
            if ($w[0] === 'General Ward A') $prefix = 'GWA';
            if ($w[0] === 'General Ward B') $prefix = 'GWB';
            if ($w[0] === 'Maternity') $prefix = 'MAT';
            
            for ($i = 1; $i <= $w[1]; $i++) {
                $bed_num = $prefix . '-' . str_pad($i, 2, '0', STR_PAD_LEFT);
                $pdo->prepare("INSERT INTO beds (ward_id, bed_number) VALUES (?, ?)")->execute([$ward_id, $bed_num]);
            }
        }
        echo "Seeded wards and beds successfully.\n";
    }

    $pdo->commit();
    echo "Migration completed successfully!\n";

} catch (Exception $e) {
    $pdo->rollBack();
    echo "Migration failed: " . $e->getMessage() . "\n";
}
