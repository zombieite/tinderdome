USE tinderdome;

CREATE TABLE event_profiles (
    user_id INT NOT NULL,
    event_class VARCHAR(255) NOT NULL,
    name VARCHAR(255) NOT NULL,
    description VARCHAR(2000) NOT NULL,
    how_to_find_me VARCHAR(200) NOT NULL,
    number_photos INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, event_class),
    CONSTRAINT event_profiles_user_fk
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
