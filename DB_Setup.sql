DROP DATABASE IF EXISTS FusionFitness;
CREATE DATABASE IF NOT EXISTS FusionFitness;
USE FusionFitness;

CREATE TABLE Users(
	UserID INT PRIMARY KEY NOT NULL,
    First_Name NVARCHAR(100) NOT NULL,
    Last_Name NVARCHAR(100) NOT NULL,
    Date_of_Birth DATE,
    Phone_Number NVARCHAR(12),
    Email VARCHAR(100) NOT NULL UNIQUE,
    User_Password NVARCHAR(100) NOT NULL
);
--
CREATE TABLE Instructors(
	InstructID INT NOT NULL,
    UserID INT NOT NULL,
    Profession NVARCHAR(100) NOT NULL,
    CONSTRAINT FK_Instructors_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID),
    PRIMARY KEY (InstructID, UserID)
);
--
CREATE TABLE Facilities(
	FacilityID INT PRIMARY KEY NOT NULL,
    Facility_Name NVARCHAR(100) NOT NULL,
	Address NVARCHAR(100) NOT NULL,
    Phone_Number NVARCHAR(15) NOT NULL,
    Facility_Type NVARCHAR(100) NOT NULL
);
-- 
CREATE TABLE Classes(
	ClassID INT NOT NULL,
    InstructID INT,
	FacilityID INT NOT NULL,
    Class_Date DATE NOT NULL,
    Class_Start_Time TIME NOT NULL,
    Class_End_Time TIME NOT NULL,
	EquipmentID NOT NULL,
    Capacity INT NOT NULL,
    CONSTRAINT FK_Classes_InstructID FOREIGN KEY (InstructID) REFERENCES Instructors(InstructID),
	PRIMARY KEY (ClassID, FacilityID)
);
--
CREATE TABLE Equipment(
	EquipmentID INT NOT NULL,
    FacilityID INT NOT NULL,
    Amount INT NOT NULL,
	Equipment_Name NVARCHAR(100) NOT NULL,
    Maintenance_Notes NVARCHAR(100) NOT NULL,
    CONSTRAINT FK_Equipment_FacilityID FOREIGN KEY (FacilityID) REFERENCES Facilities(FacilityID),
    PRIMARY KEY (EquipmentID, FacilityID)
);
--
CREATE TABLE Reservations(
    ClassID INT NOT NULL,
    UserID INT NOT NULL,
    CONSTRAINT FK_Reservations_ClassID FOREIGN KEY (ClassID) REFERENCES Classes(ClassID),
    CONSTRAINT FK_Reservations_UserID FOREIGN KEY (UserID) REFERENCES Users(UserID),
    PRIMARY KEY (ClassID, UserID)
);
--
