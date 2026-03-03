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
    -- Validate inputs.
    IF p_UserID IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ User cannot be empty!";
	END IF;
    
    IF p_ClassID IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class cannot be empty!";
	END IF;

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

DROP TRIGGER IF EXISTS AfterUserInsert;
DELIMITER //

CREATE TRIGGER AfterUserInsert
AFTER INSERT ON Users
FOR EACH ROW
BEGIN
    INSERT INTO UserInfo (UserID)
    VALUES (NEW.UserID);
END //

DELIMITER ;

DROP PROCEDURE IF EXISTS CreateNewClass;

DELIMITER $$
CREATE PROCEDURE CreateNewClass (
    IN p_InstructID INT,
    IN p_FacilityID INT,
    IN p_FacilityRoomID INT,
    IN p_Class_Date DATE,
    IN p_Class_Start_Time TIME,
    IN p_Class_End_Time TIME,
    IN p_Capacity INT,
	IN p_Title NVARCHAR(50),
	IN p_Description NVARCHAR(150)
)
BEGIN
    DECLARE v_room_capacity INT;
    DECLARE v_conflict_count INT;
    
    START TRANSACTION;
	-- Validate inputs
	IF p_InstructID IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Instructor cannot be empty!";
	END IF;
    IF p_FacilityID IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Facility cannot be empty!";
	END IF;
    IF p_Class_Date IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class Date cannot be empty!";
	END IF;
    IF p_Class_Start_Time IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class Start Time cannot be empty!";
	END IF;
    IF p_Class_End_Time IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class End Time cannot be empty!";
	END IF;
    IF p_Capacity IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Capacity cannot be empty!";
	END IF;
    IF p_Title IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Title cannot be empty!";
	END IF;
    IF p_Description IS NULL THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Description cannot be empty!";
	END IF;

    -- Check facility exists
    IF NOT EXISTS (SELECT 1 FROM Facilities WHERE FacilityID = p_FacilityID) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Facility does not exist!";
    END IF;
    
    -- Check facility room exists and get its capacity
    SELECT Capacity INTO v_room_capacity 
    FROM FacilityRooms 
    WHERE FacilityRoomID = p_FacilityRoomID AND FacilityID = p_FacilityID;

    IF v_room_capacity IS NULL THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Facility Room does not exist!";
    END IF;	
    
    -- Check if Capacity is less than 1.
    IF (p_Capacity < 1) THEN
		ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Capacity is less than 1!";
    END IF;

    -- Check if Class Capacity exceeds Room Capacity
    IF (p_Capacity > v_room_capacity) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class capacity exceeds room capacity.";
    END IF;
    
     -- Class already made check
    IF EXISTS (
        SELECT 1 FROM Classes
        WHERE InstructID = p_InstructID
          AND FacilityID = p_FacilityID
          AND FacilityRoomID = p_FacilityRoomID
          AND Class_Date = p_Class_Date
          AND Class_Start_Time = p_Class_Start_Time
          AND Class_End_Time = p_Class_End_Time
          AND Capacity = p_Capacity
          AND Title = p_Title
          AND Description = p_Description
    ) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class already exists.";
    END IF;

    -- Date check (Past date/time)
    IF p_Class_Date < CURDATE() OR (p_Class_Date = CURDATE() AND p_Class_Start_Time < CURTIME()) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Date has already passed.";
    END IF;

    -- Time conflict check
    -- Check if room is already booked for another class on the same day that overlaps in time
    SELECT COUNT(*) INTO v_conflict_count
    FROM Classes c
    WHERE c.FacilityID = p_FacilityID
      AND c.FacilityRoomID = p_FacilityRoomID
      AND c.Class_Date = p_Class_Date
      AND p_Class_Start_Time < c.Class_End_Time
      AND p_Class_End_Time > c.Class_Start_Time;

    IF v_conflict_count > 0 THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = "❌ Class has a time conflict with another class in the same room.";
    END IF;

    -- Insert Class
    INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity,Title, Description)
    VALUES (p_InstructID, p_FacilityID,p_FacilityRoomID, p_Class_Date, p_Class_Start_Time, p_Class_End_Time, p_Capacity, p_Title,
	p_Description);
    
    COMMIT;
    
    SELECT "Class created successfully!" AS Message;

END$$

DELIMITER ;
