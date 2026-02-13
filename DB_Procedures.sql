USE FusionFitness;

DROP PROCEDURE IF EXISTS RegisterForClass;

DELIMITER $$
CREATE PROCEDURE RegisterForClass (
    IN p_UserID INT,
    IN p_ClassID INT
)
BEGIN
    DECLARE class_capacity INT;
    DECLARE current_enrollment INT;
    DECLARE class_date DATE;
    DECLARE start_time TIME;
    DECLARE end_time TIME;
    DECLARE conflict_count INT;
    
    START TRANSACTION;

    -- Check class exists
    IF NOT EXISTS (SELECT 1 FROM Classes WHERE ClassID = p_ClassID) THEN
        SIGNAL SQLSTATE '45000' -- User defined exception code
        SET MESSAGE_TEXT = "Error: Class does not exist!";
    END IF;
    
    -- Check user exists
    IF NOT EXISTS (SELECT 1 FROM Users WHERE UserID = p_UserID) THEN
        SIGNAL SQLSTATE '45000' -- User defined exception code
        SET MESSAGE_TEXT = "Error: User does not exist!";
    END IF;
    
     -- Already registered check
    IF EXISTS (
        SELECT 1 FROM Reservations
        WHERE ClassID = p_ClassID
          AND UserID = p_UserID
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "Error: Already reserved this class!";
    END IF;

    -- Get class details
    SELECT Capacity, Class_Date, Class_Start_Time, Class_End_Time
    INTO class_capacity, class_date, start_time, end_time
    FROM Classes
    WHERE ClassID = p_ClassID;

    -- Date check
    IF class_date < CURDATE() THEN
		SIGNAL SQLSTATE '45000' -- User defined exception code
        SET MESSAGE_TEXT = "Error: Class is in the past!";
    END IF;

    -- Capacity check
    SELECT COUNT(*) INTO current_enrollment
    FROM Reservations
    WHERE ClassID = p_ClassID;

    IF current_enrollment >= class_capacity THEN
        SIGNAL SQLSTATE '45000' -- User defined exception code
        SET MESSAGE_TEXT = "Error: Class is at full capacity!";
    END IF;

    -- Time conflict check
    SELECT COUNT(*) INTO current_enrollment
    FROM Reservations r
    JOIN Classes c ON r.ClassID = c.ClassID
    WHERE r.UserID = p_UserID
      AND c.Class_Date = class_date
      AND start_time < c.Class_End_Time
      AND end_time > c.Class_Start_Time;

    IF conflict_count > 0 THEN
        SIGNAL SQLSTATE '45000' -- User defined exception code
        SET MESSAGE_TEXT = "Error: User is reserved for a class with a conflicting time!";
    END IF;

    -- Insert reservation
    INSERT INTO Reservations (ClassID, UserID)
    VALUES (p_ClassID, p_UserID);
    
    COMMIT;
    
    SELECT "User reserved successfully!" AS Message;

END$$

DELIMITER ;
