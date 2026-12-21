-- RutaDocs schema and sample data. Import into your existing database.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS routing_logs;
DROP TABLE IF EXISTS documents;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS offices;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE offices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  office_name VARCHAR(100) NOT NULL UNIQUE,
  location VARCHAR(150) NOT NULL,
  contact_number VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role ENUM('records_officer','office_staff') NOT NULL,
  office_id INT NOT NULL,
  FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tracking_number VARCHAR(30) NOT NULL UNIQUE,
  title VARCHAR(200) NOT NULL,
  sender VARCHAR(150) NOT NULL,
  received_date DATE NOT NULL,
  current_office_id INT NOT NULL,
  status ENUM('in_transit','received') NOT NULL DEFAULT 'received',
  FOREIGN KEY (current_office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per movement. from_office_id and forwarded_at are NULL on registration.
-- received_at is NULL while the document is in transit to to_office_id.
CREATE TABLE routing_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  document_id INT NOT NULL,
  from_office_id INT NULL,
  to_office_id INT NOT NULL,
  received_at DATETIME NULL,
  forwarded_at DATETIME NULL,
  FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
  FOREIGN KEY (from_office_id) REFERENCES offices(id),
  FOREIGN KEY (to_office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO offices (id, office_name, location, contact_number) VALUES
(1,'Records Office','Ground Floor, Room 101','000-0001'),
(2,'Mayor''s Office','Second Floor, Room 201','000-0002'),
(3,'Treasurer''s Office','Ground Floor, Room 105','000-0003'),
(4,'Engineering Office','Second Floor, Room 210','000-0004');

-- Test accounts (username / password)
--   records / Records123!
--   staff   / Staff123!
INSERT INTO users (username, password_hash, full_name, role, office_id) VALUES
('records','$2y$10$3Pa8oKFOwODLdgOPef1VkO73ILd/pZtW2Dmz3.YC4hO50ZatImhci','Sample Records Officer','records_officer',1),
('staff','$2y$10$QJNZCI.xRHhqq3lsc7YLK.TjCxwWRcGbokRP9YLnJtywlylu9DwIy','Sample Office Staff','office_staff',2);

INSERT INTO documents (id, tracking_number, title, sender, received_date, current_office_id, status) VALUES
(1,'RD-2026-0001','Request for Road Repair','Juan Sample','2026-11-02',4,'received'),
(2,'RD-2026-0002','Event Permit Application','Maria Example','2026-11-10',2,'in_transit');

INSERT INTO routing_logs (document_id, from_office_id, to_office_id, received_at, forwarded_at) VALUES
(1,NULL,1,'2026-11-02 09:00:00',NULL),
(1,1,2,'2026-11-03 10:00:00','2026-11-02 15:00:00'),
(1,2,4,'2026-11-07 08:30:00','2026-11-06 16:00:00'),
(2,NULL,1,'2026-11-10 09:15:00',NULL),
(2,1,2,NULL,'2026-11-10 14:00:00');