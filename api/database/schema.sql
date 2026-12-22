-- Money is stored in paise (integers) so totals never pick up float rounding errors.

CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  phone         VARCHAR(20)  NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','teacher','parent') NOT NULL,
  created_at    DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Only a SHA-256 of the token is stored: a leaked table cannot be used to sign in.
CREATE TABLE sessions (
  token_hash CHAR(64) PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE failed_logins (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(190) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE classrooms (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                 VARCHAR(80) NOT NULL UNIQUE,
  min_age_months       SMALLINT UNSIGNED NOT NULL,
  max_age_months       SMALLINT UNSIGNED NOT NULL, -- exclusive
  capacity             SMALLINT UNSIGNED NOT NULL,
  children_per_teacher SMALLINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE classroom_teachers (
  classroom_id INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  PRIMARY KEY (classroom_id, user_id),
  FOREIGN KEY (classroom_id) REFERENCES classrooms(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE children (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name              VARCHAR(120) NOT NULL,
  dob               DATE NOT NULL,
  parent_id         INT UNSIGNED NOT NULL,
  classroom_id      INT UNSIGNED NOT NULL,
  allergies         VARCHAR(255) NULL,
  monthly_fee_paise INT UNSIGNED NOT NULL,
  enrolled_on       DATE NOT NULL,
  withdrawn_on      DATE NULL,
  FOREIGN KEY (parent_id) REFERENCES users(id),
  FOREIGN KEY (classroom_id) REFERENCES classrooms(id),
  INDEX (classroom_id, withdrawn_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE enquiries (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_name  VARCHAR(120) NOT NULL,
  dob         DATE NOT NULL,
  parent_name VARCHAR(120) NOT NULL,
  email       VARCHAR(190) NOT NULL,
  phone       VARCHAR(20) NOT NULL,
  message     VARCHAR(1000) NULL,
  status      ENUM('new','visit_booked','waitlisted','enrolled','closed') NOT NULL DEFAULT 'new',
  visit_on    DATE NULL,
  child_id    INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL,
  FOREIGN KEY (child_id) REFERENCES children(id),
  INDEX (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE authorised_pickups (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_id   INT UNSIGNED NOT NULL,
  name       VARCHAR(120) NOT NULL,
  relation   VARCHAR(60) NOT NULL,
  phone      VARCHAR(20) NOT NULL,
  revoked_at DATETIME NULL, -- kept, not deleted: past check-outs still refer to it
  FOREIGN KEY (child_id) REFERENCES children(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE attendance (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_id       INT UNSIGNED NOT NULL,
  day            DATE NOT NULL,
  checked_in_at  DATETIME NOT NULL,
  checked_in_by  INT UNSIGNED NOT NULL,
  checked_out_at DATETIME NULL,
  checked_out_by INT UNSIGNED NULL,
  pickup_id      INT UNSIGNED NULL,
  late_fee_paise INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY one_entry_per_day (child_id, day),
  INDEX (day),
  FOREIGN KEY (child_id) REFERENCES children(id),
  FOREIGN KEY (checked_in_by) REFERENCES users(id),
  FOREIGN KEY (checked_out_by) REFERENCES users(id),
  FOREIGN KEY (pickup_id) REFERENCES authorised_pickups(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE daily_updates (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_id   INT UNSIGNED NOT NULL,
  author_id  INT UNSIGNED NOT NULL,
  kind       ENUM('meal','nap','activity','note') NOT NULL,
  body       VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (child_id) REFERENCES children(id),
  FOREIGN KEY (author_id) REFERENCES users(id),
  INDEX (child_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE invoices (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_id    INT UNSIGNED NOT NULL,
  period      CHAR(7) NOT NULL, -- YYYY-MM
  total_paise INT UNSIGNED NOT NULL,
  paid_paise  INT UNSIGNED NOT NULL DEFAULT 0,
  due_on      DATE NOT NULL,
  created_at  DATETIME NOT NULL,
  UNIQUE KEY one_invoice_per_month (child_id, period),
  FOREIGN KEY (child_id) REFERENCES children(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE invoice_lines (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id   INT UNSIGNED NOT NULL,
  description  VARCHAR(190) NOT NULL,
  amount_paise INT UNSIGNED NOT NULL,
  FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payments (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id      INT UNSIGNED NOT NULL,
  amount_paise    INT UNSIGNED NOT NULL,
  method          ENUM('upi','cash','card','bank_transfer') NOT NULL,
  idempotency_key VARCHAR(64) NOT NULL UNIQUE,
  received_by     INT UNSIGNED NOT NULL,
  paid_at         DATETIME NOT NULL,
  FOREIGN KEY (invoice_id) REFERENCES invoices(id),
  FOREIGN KEY (received_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_log (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  action     VARCHAR(60) NOT NULL,
  subject_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  INDEX (action, subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
