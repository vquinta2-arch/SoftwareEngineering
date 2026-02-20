USE FusionFitness;

DROP PROCEDURE IF EXISTS RegisterForClass;

DELIMITER $$
CREATE PROCEDURE RegisterForClass (
    IN p_UserID INT,
    IN p_ClassID INT
)
BEGIN
    DECLARE v_capacity INT;
    DECLARE v_current_enrollment INT;
    DECLARE v_class_date DATE;
    DECLARE v_start_time TIME;
    DECLARE v_end_time TIME;
    DECLARE v_conflict_count INT;
    
    START TRANSACTION;

    -- Check class exists
    IF NOT EXISTS (SELECT 1 FROM Classes WHERE ClassID = p_ClassID) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class does not exist!";
    END IF;
    
    -- Check user exists
    IF NOT EXISTS (SELECT 1 FROM Users WHERE UserID = p_UserID) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ User does not exist!";
    END IF;
    
     -- Already registered check
    IF EXISTS (
        SELECT 1 FROM Reservations
        WHERE ClassID = p_ClassID
          AND UserID = p_UserID
    ) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Already registered for this class.";
    END IF;

    -- Get class details
    SELECT Capacity, Class_Date, Class_Start_Time, Class_End_Time
    INTO v_capacity, v_class_date, v_start_time, v_end_time
    FROM Classes
    WHERE ClassID = p_ClassID
    LIMIT 1;

    -- Date check (Past date/time)
    IF v_class_date < CURDATE() OR (v_class_date = CURDATE() AND v_start_time < CURTIME()) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Cannot register for past classes.";
    END IF;

    -- Capacity check
    SELECT COUNT(*) INTO v_current_enrollment
    FROM Reservations
    WHERE ClassID = p_ClassID;

    IF v_current_enrollment >= v_capacity THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class is at full capacity.";
    END IF;

    -- Time conflict check
    -- Check if user is already reserved for a class on the same day that overlaps in time
    SELECT COUNT(*) INTO v_conflict_count
    FROM Reservations r
    JOIN Classes c ON r.ClassID = c.ClassID
    WHERE r.UserID = p_UserID
      AND c.Class_Date = v_class_date
      AND v_start_time < c.Class_End_Time
      AND v_end_time > c.Class_Start_Time;

    IF v_conflict_count > 0 THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class has a time conflict with another class.";
    END IF;

    -- Insert reservation
    INSERT INTO Reservations (ClassID, UserID)
    VALUES (p_ClassID, p_UserID);
    
    COMMIT;
    
    SELECT "User reserved successfully!" AS Message;

END$$

DELIMITER ;

DELIMITER //

CREATE TRIGGER AfterUserInsert
AFTER INSERT ON Users
FOR EACH ROW
BEGIN
    INSERT INTO UserInfo (UserID)
    VALUES (NEW.UserID);
END //

DELIMITER ;
