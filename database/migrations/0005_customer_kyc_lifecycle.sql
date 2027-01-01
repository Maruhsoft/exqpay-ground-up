-- Customer KYC lifecycle and private document metadata.
ALTER TABLE customers
    ADD COLUMN kyc_status ENUM('not_started','pending','action_required','approved','rejected') NOT NULL DEFAULT 'not_started',
    ADD COLUMN kyc_level ENUM('none','basic','standard','enhanced') NOT NULL DEFAULT 'none',
    ADD COLUMN kyc_reviewed_at DATETIME(6) NULL,
    ADD COLUMN kyc_reviewed_by BIGINT UNSIGNED NULL,
    ADD KEY ix_customer_kyc_status(kyc_status,created_at),
    ADD CONSTRAINT fk_customer_kyc_reviewer FOREIGN KEY(kyc_reviewed_by) REFERENCES admins(id);

CREATE TABLE customer_kyc_submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    submission_number SMALLINT UNSIGNED NOT NULL,
    status ENUM('pending','action_required','approved','rejected','superseded') NOT NULL DEFAULT 'pending',
    legal_name VARCHAR(160) NOT NULL,
    date_of_birth DATE NOT NULL,
    country_code CHAR(2) NOT NULL,
    residential_address VARCHAR(500) NOT NULL,
    document_type ENUM('national_id','passport','drivers_license','residence_permit') NOT NULL,
    document_number_ciphertext VARBINARY(1024) NOT NULL,
    document_number_fingerprint BINARY(32) NOT NULL,
    submitted_at DATETIME(6) NOT NULL,
    reviewed_at DATETIME(6) NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    decision_reason VARCHAR(1000) NULL,
    requested_information VARCHAR(1000) NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    UNIQUE KEY uq_kyc_customer_submission(customer_id,submission_number),
    KEY ix_kyc_review_queue(status,submitted_at),
    KEY ix_kyc_customer_status(customer_id,status),
    CONSTRAINT fk_kyc_submission_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
    CONSTRAINT fk_kyc_submission_reviewer FOREIGN KEY(reviewed_by) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_kyc_documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT UNSIGNED NOT NULL,
    document_kind ENUM('identity_front','identity_back','selfie','address_proof','supporting') NOT NULL,
    storage_key VARCHAR(255) NOT NULL,
    original_filename VARCHAR(180) NOT NULL,
    detected_mime VARCHAR(100) NOT NULL,
    byte_size BIGINT UNSIGNED NOT NULL,
    sha256 BINARY(32) NOT NULL,
    uploaded_at DATETIME(6) NOT NULL,
    deleted_at DATETIME(6) NULL,
    UNIQUE KEY uq_kyc_document_storage_key(storage_key),
    KEY ix_kyc_document_submission(submission_id,deleted_at),
    CONSTRAINT fk_kyc_document_submission FOREIGN KEY(submission_id) REFERENCES customer_kyc_submissions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_kyc_review_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('submitted','requested_information','resubmitted','approved','rejected') NOT NULL,
    reason VARCHAR(1000) NULL,
    metadata JSON NULL,
    created_at DATETIME(6) NOT NULL,
    KEY ix_kyc_review_event_submission(submission_id,created_at),
    CONSTRAINT fk_kyc_event_submission FOREIGN KEY(submission_id) REFERENCES customer_kyc_submissions(id),
    CONSTRAINT fk_kyc_event_admin FOREIGN KEY(admin_id) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
