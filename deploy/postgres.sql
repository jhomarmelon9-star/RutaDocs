CREATE TABLE offices (
  id SERIAL PRIMARY KEY,
  office_name VARCHAR(100) NOT NULL UNIQUE,
  location VARCHAR(150) NOT NULL,
  contact_number VARCHAR(30) NOT NULL
);

CREATE TABLE users (
  id SERIAL PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role VARCHAR(24) NOT NULL CHECK (role IN ('records_officer','office_staff')),
  office_id INT NOT NULL,
  FOREIGN KEY (office_id) REFERENCES offices(id)
);

CREATE TABLE documents (
  id SERIAL PRIMARY KEY,
  tracking_number VARCHAR(30) NOT NULL UNIQUE,
  title VARCHAR(200) NOT NULL,
  sender VARCHAR(150) NOT NULL,
  received_date DATE NOT NULL,
  current_office_id INT NOT NULL,
  status VARCHAR(16) CHECK (status IN ('in_transit','received')) NOT NULL DEFAULT 'received',
  FOREIGN KEY (current_office_id) REFERENCES offices(id)
);

-- One row per movement. from_office_id and forwarded_at are NULL on registration.
-- received_at is NULL while the document is in transit to to_office_id.
CREATE TABLE routing_logs (
  id SERIAL PRIMARY KEY,
  document_id INT NOT NULL,
  from_office_id INT NULL,
  to_office_id INT NOT NULL,
  received_at TIMESTAMP NULL,
  forwarded_at TIMESTAMP NULL,
  FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
  FOREIGN KEY (from_office_id) REFERENCES offices(id),
  FOREIGN KEY (to_office_id) REFERENCES offices(id)
);

INSERT INTO offices (id, office_name, location, contact_number) VALUES
(1,'Records Office','Ground Floor, Room 101','000-0001'),
(2,'Mayor''s Office','Second Floor, Room 201','000-0002'),
(3,'Treasurer''s Office','Ground Floor, Room 105','000-0003'),
(4,'Engineering Office','Second Floor, Room 210','000-0004');

CREATE TABLE IF NOT EXISTS app_sessions (
  token_hash CHAR(64) PRIMARY KEY,
  user_id INT NOT NULL,
  expires_at BIGINT NOT NULL,

  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX sessions_expiry ON app_sessions(expires_at);
SELECT setval('offices_id_seq', 4);
