-- Bind OAuth state to an authenticated customer account-linking operation.
ALTER TABLE customer_oauth_states
    ADD COLUMN purpose ENUM('login','link') NOT NULL DEFAULT 'login' AFTER redirect_uri,
    ADD COLUMN customer_id BIGINT UNSIGNED NULL AFTER purpose,
    ADD KEY ix_customer_oauth_state_customer(customer_id,purpose,consumed_at),
    ADD CONSTRAINT fk_customer_oauth_state_customer FOREIGN KEY(customer_id) REFERENCES customers(id);
