DROP DATABASE IF EXISTS FitAustin;
CREATE DATABASE IF NOT EXISTS FitAustin;
USE FitAustin;

CREATE TABLE Users(
	UserID INT PRIMARY KEY AUTO_INCREMENT UNIQUE NOT NULL,
    First_Name NVARCHAR(100) NOT NULL,
    Last_Name NVARCHAR(100) NOT NULL,
    Date_of_Birth DATE,
    Phone_Number NVARCHAR(12),
    Email VARCHAR(100) NOT NULL UNIQUE,
    User_Password NVARCHAR(256) NOT NULL,
    Registration_Date DATE DEFAULT (CURRENT_DATE),
    Status ENUM('active', 'deactivated') DEFAULT 'active'
);

ALTER TABLE Users AUTO_INCREMENT = 1000;

CREATE TABLE UserInfo(
	UserID INT PRIMARY KEY NOT NULL,
	Profile_Bio TEXT,
    Profile_Photo_Path NVARCHAR(255),
	CONSTRAINT FK_UserInfo_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE
);
--
CREATE TABLE Admins(
	AdminID INT AUTO_INCREMENT UNIQUE NOT NULL,
    UserID INT NOT NULL,
    Hours_Start_Time TIME NOT NULL DEFAULT '09:00:00',
    Hours_End_Time TIME NOT NULL DEFAULT '17:00:00',
    Status ENUM('active', 'deactivated') DEFAULT 'active',
    CONSTRAINT FK_Admin_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID),
    PRIMARY KEY (AdminID, UserID)
);

ALTER TABLE Admins AUTO_INCREMENT = 1000;
--

CREATE TABLE Instructors(
	InstructID INT AUTO_INCREMENT UNIQUE NOT NULL,
    UserID INT NOT NULL,
    Profession NVARCHAR(100) NOT NULL,
    Hours_Start_Time TIME NOT NULL DEFAULT '09:00:00',
    Hours_End_Time TIME NOT NULL DEFAULT '17:00:00',
    Status ENUM('active', 'deactivated') DEFAULT 'active',
    CONSTRAINT FK_Instructors_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID),
    PRIMARY KEY (InstructID, UserID)
);

ALTER TABLE Instructors AUTO_INCREMENT = 1000;
--
CREATE TABLE Facilities(
	FacilityID INT AUTO_INCREMENT PRIMARY KEY NOT NULL,
    Facility_Name NVARCHAR(100) NOT NULL,
	Address NVARCHAR(100) NOT NULL,
    Phone_Number NVARCHAR(15) NOT NULL,
    Facility_Type NVARCHAR(100) NOT NULL,
    Status ENUM('active', 'deactivated') DEFAULT 'active'
);

ALTER TABLE Facilities AUTO_INCREMENT = 1000;
-- 
CREATE TABLE FacilityManagers(
	FacilityManagerID INT AUTO_INCREMENT UNIQUE NOT NULL,
    UserID INT NOT NULL,
    FacilityID INT NOT NULL,
    Hours_Start_Time TIME NOT NULL DEFAULT '09:00:00',
    Hours_End_Time TIME NOT NULL DEFAULT '17:00:00',
    Status ENUM('active', 'deactivated') DEFAULT 'active',
    CONSTRAINT FK_FacilityManagers_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID),
    CONSTRAINT FK_FacilityManagerss_FacilityID FOREIGN KEY (FacilityID) REFERENCES Facilities(FacilityID),
    PRIMARY KEY (FacilityManagerID, UserID)
);

ALTER TABLE FacilityManagers AUTO_INCREMENT = 1000;
--
CREATE TABLE FacilityRooms(
	FacilityRoomID INT AUTO_INCREMENT UNIQUE NOT NULL,
    FacilityID INT NOT NULL,
    Room_Name NVARCHAR(50) NOT NULL,
    Capacity INT NOT NULL,
    Description NVARCHAR(150) NOT NULL,
    Status ENUM('active', 'deactivated') DEFAULT 'active',
    CONSTRAINT FK_FacilityRooms_FacilityID FOREIGN KEY (FacilityID) REFERENCES Facilities(FacilityID),
    PRIMARY KEY (FacilityRoomID, FacilityID)
);

ALTER TABLE FacilityRooms AUTO_INCREMENT = 1000;
--
-- Addition of overriding fields for Sprint 5
CREATE TABLE Classes(
	ClassID INT AUTO_INCREMENT UNIQUE NOT NULL,
    InstructID INT,
	FacilityID INT NOT NULL,
	FacilityRoomID INT NOT NULL,
    Class_Date DATE NOT NULL,
    Class_Start_Time TIME NOT NULL,
    Class_End_Time TIME NOT NULL,
    Capacity INT NOT NULL,
	Title NVARCHAR(50) NOT NULL,
	Description NVARCHAR(150) NOT NULL,
    Status ENUM('active', 'deactivated') DEFAULT 'active',
    Cancel_Reason TEXT DEFAULT NULL,
    Cancelled_By_UserID INT DEFAULT NULL,
    Cancelled_At DATETIME DEFAULT NULL,
    CONSTRAINT FK_Classes_InstructID FOREIGN KEY (InstructID) REFERENCES Instructors(InstructID),
	CONSTRAINT FK_Classes_FacilityID FOREIGN KEY (FacilityID) REFERENCES Facilities(FacilityID),
	CONSTRAINT FK_Classes_FacilityRoomID FOREIGN KEY (FacilityRoomID) REFERENCES FacilityRooms(FacilityRoomID),
    CONSTRAINT FK_Classes_CancelledBy  FOREIGN KEY (Cancelled_By_UserID) REFERENCES Users(UserID) ON DELETE SET NULL,
	PRIMARY KEY (ClassID, FacilityID, FacilityRoomID)
);

ALTER TABLE Classes AUTO_INCREMENT = 1000;
--
CREATE TABLE Equipment(
	EquipmentID INT AUTO_INCREMENT UNIQUE NOT NULL,
    FacilityID INT NOT NULL,
    Amount INT NOT NULL,
	Equipment_Name NVARCHAR(100) NOT NULL,
    Maintenance_Notes NVARCHAR(100) NOT NULL,
    Status ENUM('active', 'deactivated') DEFAULT 'active',
    CONSTRAINT FK_Equipment_FacilityID FOREIGN KEY (FacilityID) REFERENCES Facilities(FacilityID),
    PRIMARY KEY (EquipmentID, FacilityID)
);

ALTER TABLE Equipment AUTO_INCREMENT = 1000;
--
-- Sprint 5 Updated Reservations table to include the deletion + status
CREATE TABLE Reservations(
    ClassID INT NOT NULL,
    UserID INT NOT NULL,
    Status ENUM('active', 'deactivated') DEFAULT 'active',
    Cancel_Reason TEXT DEFAULT NULL,
    Cancelled_By_UserID INT DEFAULT NULL,
    Cancelled_At DATETIME DEFAULT NULL,
    CONSTRAINT FK_Reservations_ClassID FOREIGN KEY (ClassID) REFERENCES Classes(ClassID),
    CONSTRAINT FK_Reservations_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID),
    CONSTRAINT FK_Reservations_CancelledBy FOREIGN KEY (Cancelled_By_UserID) REFERENCES Users(UserID),
    PRIMARY KEY (ClassID, UserID)
);
--
CREATE TABLE Equipment_Reservations(
	ClassID INT NOT NULL,
	EquipmentID INT NOT NULL,
	CONSTRAINT FK_Eq_Reservation_ClassID FOREIGN KEY (ClassID) REFERENCES Classes(ClassID),
	CONSTRAINT FK_Eq_Reservations_EquipmentID FOREIGN KEY (EquipmentID) REFERENCES Equipment(EquipmentID)
);
--
CREATE TABLE Reservation_History(
	UserID INT NOT NULL,
    ClassID INT NOT NULL,
    Instructor_FName NVARCHAR(100) NOT NULL,
    Instructor_LName NVARCHAR(100) NOT NULL,
    Facility_Name NVARCHAR(100) NOT NULL,
    Facility_Addr NVARCHAR(100) NOT NULL,
    Class_Date DATE NOT NULL,
    Class_Start_Time TIME NOT NULL,
    Class_End_Time TIME NOT NULL,
    Class_Title NVARCHAR(50) NOT NULL,
    Class_Desc NVARCHAR(150) NOT NULL,
    Capacity INT NOT NULL,
	Room_Name NVARCHAR(50) NOT NULL,
    Rating INT DEFAULT NULL,
    CONSTRAINT FK_Reservation_History_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID),
    CONSTRAINT UNIQUE KEY UserID_ClassID (UserID, ClassID)
);

-- ─────────────────────────────────────────────────────────────────
-- Sprint 4: Notification tracking table
-- Prevents the cron job from emailing the same user twice for the same class.
-- ─────────────────────────────────────────────────────────────────
 
CREATE TABLE IF NOT EXISTS Notifications_Sent (
    NotificationID INT AUTO_INCREMENT PRIMARY KEY,
    UserID         INT          NOT NULL,
    ClassID        INT          NOT NULL,
    SentAt         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    NotifType      VARCHAR(20)  NOT NULL DEFAULT 'upcoming',  -- 'upcoming' | 'staff_new_booking'
    UNIQUE KEY uq_user_class_type (UserID, ClassID, NotifType),


    FOREIGN KEY (UserID)  REFERENCES Users(UserID)   ON DELETE CASCADE,
    FOREIGN KEY (ClassID) REFERENCES Classes(ClassID) ON DELETE CASCADE
);
