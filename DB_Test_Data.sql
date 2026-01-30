USE fusionfitness;

-- create a default user, and 3 instructor users.
INSERT INTO Users (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password) VALUES
("default", "account", "2026-01-29", "512-432-5656", "default@gmail.com", "default1"),
("John", "Green", "2005-01-04", "512-221-8731", "johng23@gmail.com", "turducken"),
("Jane", "Doe", "1999-07-13", "512-840-7835", "janedoe78@gmail.com", "missingPers0ns"),
("Riley", "Jenkins", "2001-03-06", "512-923-0692", "rileyjen@gmail.com", "w@lk1ngs!");

-- create 3 instructors
INSERT INTO Instructors (UserID, Profession) VALUES
(1001, "Coach"),
(1002, "Trainer"),
(1003, "Swim Instructor");

-- create 3 facilities
INSERT INTO Facilities (Facility_Name, Address, Phone_Number, Facility_Type) VALUES
("","","",""),
("","","",""),
("","","","");

-- create 3 classes, one for each facility
INSERT INTO Classes (InstructID, FacilityID, Class_Date, Class_Start_Time, Class_End_Time, Capacity) VALUES
(null,null,"","","",""),
(null,null,"","","",""),
(null,null,"","","","");

-- create 3 equipments, one for each facility
INSERT INTO Equipment (FacilityID, Amount, Equipment_Name, Maintenance_Notes) VALUES
(null,0,"",""),
(null,0,"",""),
(null,0,"","");

-- create 3 Reservations
INSERT INTO Reservations (ClassID, UserID) VALUES
(null,null),
(null,null),
(null,null);

-- create 3 equipment reservations
INSERT INTO Equipment_Reservations (ClassID, EquipmentID) VALUES
(null,null),
(null,null),
(null,null);

SELECT * FROM Users;
SELECT * FROM Instructors;
SELECT * FROM Facilities;
SELECT * FROM Classes;
SELECT * FROM Equipment;
SELECT * FROM Reservations;
SELECT * FROM Equipment_Reservations;
