USE FitAustin;

DROP PROCEDURE IF EXISTS RegisterForClass;
DROP PROCEDURE IF EXISTS SearchForClass;
DROP PROCEDURE IF EXISTS CreateNewClass;
DROP TRIGGER IF EXISTS AfterUserInsert;
DROP PROCEDURE IF EXISTS ArchiveOldReservations;

DELIMITER $$

-- PROCEDURE: RegisterForClass (Updated for Soft-Delete Re-booking)
DROP PROCEDURE IF EXISTS RegisterForClass $$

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
    DECLARE v_user_status ENUM('active', 'deactivated');
    DECLARE v_class_status ENUM('active', 'deactivated');
    DECLARE v_existing_res_status ENUM('active', 'deactivated');
    
    START TRANSACTION;

    -- 1. Validate inputs
    IF p_UserID IS NULL OR p_ClassID IS NULL THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ User and Class ID are required!";
    END IF;

    -- 2. Check user status
    SELECT Status INTO v_user_status FROM Users WHERE UserID = p_UserID;
    IF v_user_status IS NULL THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ User does not exist!";
    END IF;
    
    IF v_user_status = 'deactivated' THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ User account is deactivated.";
    END IF;

    -- 3. Check class existence and status
    SELECT Status, Capacity, Class_Date, Class_Start_Time, Class_End_Time
    INTO v_class_status, v_capacity, v_class_date, v_start_time, v_end_time
    FROM Classes
    WHERE ClassID = p_ClassID;

    IF v_class_status IS NULL THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Class does not exist!";
    END IF;

    IF v_class_status = 'deactivated' THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ This class has been cancelled or deactivated.";
    END IF;

    -- 4. Check for existing registration record
    SELECT Status INTO v_existing_res_status 
    FROM Reservations 
    WHERE ClassID = p_ClassID AND UserID = p_UserID;

    -- Only block if the current reservation is already ACTIVE
    IF v_existing_res_status = 'active' THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Already registered and active for this class.";
    END IF;

    -- 5. Prevent instructor from registering for their own class
    IF EXISTS (
        SELECT 1 FROM Classes c
        JOIN Instructors i ON c.InstructID = i.InstructID
        WHERE c.ClassID = p_ClassID AND i.UserID = p_UserID
    ) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Instructors cannot register for their own classes.";
    END IF;

    -- 6. Date check (Past date/time)
    IF v_class_date < CURDATE() OR (v_class_date = CURDATE() AND v_start_time < CURTIME()) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Cannot register for past classes.";
    END IF;

    -- 7. Capacity check (Only count ACTIVE students)
    SELECT COUNT(*) INTO v_current_enrollment
    FROM Reservations WHERE ClassID = p_ClassID AND Status = 'active';

    IF v_current_enrollment >= v_capacity THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Class is at full capacity.";
    END IF;

    -- 8. Time conflict check (Only against other ACTIVE classes)
    SELECT COUNT(*) INTO v_conflict_count
    FROM Reservations r
    JOIN Classes c ON r.ClassID = c.ClassID
    WHERE r.UserID = p_UserID
      AND r.Status = 'active'
      AND c.Class_Date = v_class_date
      AND v_start_time < c.Class_End_Time
      AND v_end_time > c.Class_Start_Time
      AND c.Status = 'active';

    IF v_conflict_count > 0 THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Time conflict with another active reservation.";
    END IF;

    -- 9. THE FIX: Reactivate or Insert
    IF v_existing_res_status = 'deactivated' THEN
        -- Clear cancellation audit data and set to active
        UPDATE Reservations 
        SET Status = 'active', 
            Cancel_Reason = NULL, 
            Cancelled_By_UserID = NULL, 
            Cancelled_At = NULL
        WHERE ClassID = p_ClassID AND UserID = p_UserID;
    ELSE
        -- Fresh registration
        INSERT INTO Reservations (ClassID, UserID, Status)
        VALUES (p_ClassID, p_UserID, 'active');
    END IF;
    
    COMMIT;
    
    SELECT "User reserved successfully!" AS Message;
END $$

-- TRIGGER: AfterUserInsert
CREATE TRIGGER AfterUserInsert
AFTER INSERT ON Users
FOR EACH ROW
BEGIN
    INSERT INTO UserInfo (UserID)
    VALUES (NEW.UserID);
END $$

-- PROCEDURE: CreateNewClass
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
    DECLARE v_instr_start TIME;
    DECLARE v_instr_end TIME;
    DECLARE v_instr_status ENUM('active', 'deactivated');
    DECLARE v_fac_status ENUM('active', 'deactivated');
    DECLARE v_room_status ENUM('active', 'deactivated');
    
    START TRANSACTION;

    -- Validate inputs
    IF p_FacilityID IS NULL OR p_Class_Date IS NULL OR 
       p_Class_Start_Time IS NULL OR p_Class_End_Time IS NULL OR p_Capacity IS NULL OR 
       p_Title IS NULL OR p_Description IS NULL THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Required fields cannot be empty!";
    END IF;

    -- Check facility existence and status
    SELECT Status INTO v_fac_status FROM Facilities WHERE FacilityID = p_FacilityID;
    IF v_fac_status IS NULL THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Facility does not exist!";
    END IF;
    
    IF v_fac_status = 'deactivated' THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Cannot create class in a deactivated facility.";
    END IF;
    
    -- Check facility room capacity and status
    SELECT Capacity, Status INTO v_room_capacity, v_room_status 
    FROM FacilityRooms 
    WHERE FacilityRoomID = p_FacilityRoomID AND FacilityID = p_FacilityID;

    IF v_room_capacity IS NULL THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Facility Room does not exist!";
    END IF;    

    IF v_room_status = 'deactivated' THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Cannot create class in a deactivated room.";
    END IF;
    
    -- Logic checks
    IF (p_Capacity < 1) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Capacity is less than 1!";
    END IF;

    IF (p_Capacity > v_room_capacity) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Class capacity exceeds room capacity.";
    END IF;

    IF p_Class_Date < CURDATE() OR (p_Class_Date = CURDATE() AND p_Class_Start_Time < CURTIME()) THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Date/time has already passed.";
    END IF;

    -- Ensure class doesn't wrap around to the next day
    IF p_Class_Start_Time >= p_Class_End_Time THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Classes must start & end on the same day.";
    END IF;

    -- Instructor checks (if one is assigned)
    IF p_InstructID IS NOT NULL THEN
        -- Check instructor existence, hours, and status
        SELECT Hours_Start_Time, Hours_End_Time, Status 
        INTO v_instr_start, v_instr_end, v_instr_status
        FROM Instructors 
        WHERE InstructID = p_InstructID;

        IF v_instr_start IS NULL THEN
            ROLLBACK;
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Instructor does not exist!";
        END IF;

        IF v_instr_status = 'deactivated' THEN
            ROLLBACK;
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Instructor is currently deactivated.";
        END IF;

        -- Check working hours
        IF p_Class_Start_Time < v_instr_start OR p_Class_End_Time > v_instr_end THEN
            ROLLBACK;
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Class time is outside of Instructor's working hours.";
        END IF;

        -- Check instructor time conflict (only with active classes)
        SELECT COUNT(*) INTO v_conflict_count
        FROM Classes
        WHERE InstructID = p_InstructID
          AND Class_Date = p_Class_Date
          AND p_Class_Start_Time < Class_End_Time
          AND p_Class_End_Time > Class_Start_Time
          AND Status = 'active';

        IF v_conflict_count > 0 THEN
            ROLLBACK;
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Instructor has a time conflict with another active class.";
        END IF;
    END IF;

    -- Room conflict check (only with active classes)
    SELECT COUNT(*) INTO v_conflict_count
    FROM Classes c
    WHERE c.FacilityID = p_FacilityID
      AND c.FacilityRoomID = p_FacilityRoomID
      AND c.Class_Date = p_Class_Date
      AND p_Class_Start_Time < c.Class_End_Time
      AND p_Class_End_Time > c.Class_Start_Time
      AND c.Status = 'active';

    IF v_conflict_count > 0 THEN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = "❌ Room time conflict with another active class.";
    END IF;

    -- Insert Class
    INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
    VALUES (p_InstructID, p_FacilityID, p_FacilityRoomID, p_Class_Date, p_Class_Start_Time, p_Class_End_Time, p_Capacity, p_Title, p_Description);
    
    COMMIT;
    
    SELECT "Class created successfully!" AS Message;
END $$

-- PROCEDURE: SearchForClass
CREATE PROCEDURE SearchForClass (
    IN p_ClassID INT
)
BEGIN
	SELECT
		target.ClassID,
		target.Title,
		target.Class_Date,
		target.Class_Start_Time,
		target.Class_End_Time,
		f.Facility_Name,
		fr.Room_Name,
		CONCAT(u.First_Name, ' ', u.Last_Name) AS Instructor
	FROM Classes AS target
	JOIN Classes AS original ON target.Title = original.Title
	JOIN Facilities f ON target.FacilityID = f.FacilityID
	JOIN FacilityRooms fr ON target.FacilityRoomID = fr.FacilityRoomID
	JOIN Instructors i ON target.InstructID = i.InstructID
    JOIN Users u ON i.UserID = u.UserID
	WHERE original.ClassID = p_ClassID 
		AND target.ClassID <> p_ClassID
        AND target.Status = 'active'
        AND f.Status = 'active'
        AND fr.Status = 'active'
        AND i.Status = 'active'
        AND u.Status = 'active'
		AND (target.Class_Date > CURDATE() OR (target.Class_Date = CURDATE() AND target.Class_Start_Time > CURTIME()))
		AND (SELECT COUNT(*) FROM Reservations WHERE ClassID = target.ClassID) < target.Capacity
	ORDER BY target.Class_Date, target.Class_Start_Time;
END $$

-- Enable Event Scheduler
SET GLOBAL event_scheduler = ON;

CREATE PROCEDURE ArchiveOldReservations()
BEGIN
    START TRANSACTION;
    
    -- Move past reservations to Reservation_History
    -- Captures both active and cancelled (deactivated) reservations for the history log.
    INSERT INTO Reservation_History (
        UserID, 
        ClassID,
        Instructor_FName, 
        Instructor_LName, 
        Facility_Name, 
        Facility_Addr, 
        Class_Date, 
        Class_Start_Time, 
        Class_End_Time, 
        Class_Title, 
        Class_Desc, 
        Capacity,
        Room_Name
    )
    SELECT 
        r.UserID, 
        r.ClassID,
        u_inst.First_Name, 
        u_inst.Last_Name, 
        f.Facility_Name, 
        f.Address, 
        c.Class_Date, 
        c.Class_Start_Time, 
        c.Class_End_Time, 
        c.Title, 
        c.Description, 
        c.Capacity,
        fr.Room_Name
    FROM Reservations r
    JOIN Classes c ON r.ClassID = c.ClassID
    JOIN Instructors i ON c.InstructID = i.InstructID
    JOIN Users u_inst ON i.UserID = u_inst.UserID
    JOIN Facilities f ON c.FacilityID = f.FacilityID
    JOIN FacilityRooms fr ON c.FacilityRoomID = fr.FacilityRoomID AND c.FacilityID = fr.FacilityID
    WHERE TIMESTAMP(c.Class_Date, c.Class_End_Time) < NOW()
    AND r.Status = 'active';
	
    SET SQL_SAFE_UPDATES = 0;
    -- Delete the archived records from active Reservations
    DELETE r FROM Reservations r
    JOIN Classes c ON r.ClassID = c.ClassID
    WHERE TIMESTAMP(c.Class_Date, c.Class_End_Time) < NOW()
    AND r.Status = 'active';
    SET SQL_SAFE_UPDATES = 1;
    
    COMMIT;
END$$
DELIMITER ;

-- Create an event to automate archivalevery 15 minutes.
DROP EVENT IF EXISTS ReservationArchive;
CREATE EVENT ReservationArchive
ON SCHEDULE EVERY 15 MINUTE
DO
    CALL ArchiveOldReservations();

-- Create the Safety Procedure for Rating
DROP PROCEDURE IF EXISTS RateReservation;
DELIMITER $$
CREATE PROCEDURE RateReservation(
    IN p_UserID INT,
    IN p_ClassID INT,
    IN p_Rating INT
)
BEGIN
    
    IF p_Rating < 1 OR p_Rating > 5 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid rating: Must be between 1 and 5.';
    END IF;
	
    UPDATE Reservation_History 
    SET Rating = p_Rating 
    WHERE UserID = p_UserID AND ClassID = p_ClassID;
END $$
DELIMITER ;

-- Indexes for speeding up the registration process in the low ram environemnt of the droplet
CREATE INDEX idx_res_user_status ON Reservations(UserID, Status);
CREATE INDEX idx_res_class_status ON Reservations(ClassID, Status);
CREATE INDEX idx_class_date_time ON Classes(Class_Date, Class_Start_Time, Class_End_Time, Status);
CREATE INDEX idx_class_instructor ON Classes(ClassID, InstructID);
