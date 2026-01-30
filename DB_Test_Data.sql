USE FusionFitness;

# Passwords not hashed: default1, turducken, missingPers0ns, w@lk1ngs!
# In Order:
# $2y$10$Qb9al0sSn6bdH37zxuuZ8.BHvO20Zac7MMHr9Y5gNW0XZLTSqclo2
# $2y$10$ckof7pwGDhRAXBQUMfd4pe8Of6JXj5NxP3X4PNCdN3vemh.diqyPq
# $2y$10$WfqoFNZklPAtdhLirfihueFz8DWEubV8Bke3FEmZxd3hqG4okuaSG
# $2y$10$8FpFlZbhmrpvD8Twarbdv.8tJxrKpkmAnyoWKsJXnzHlxq/nK3fW6

-- create a default user, and 3 instructor users.
INSERT INTO Users (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password) VALUES
("default", "account", "2026-01-29", "512-432-5656", "default@gmail.com", "$2y$10$Qb9al0sSn6bdH37zxuuZ8.BHvO20Zac7MMHr9Y5gNW0XZLTSqclo2"),
("John", "Green", "2005-01-04", "512-221-8731", "johng23@gmail.com", "$2y$10$ckof7pwGDhRAXBQUMfd4pe8Of6JXj5NxP3X4PNCdN3vemh.diqyPq"),
("Jane", "Doe", "1999-07-13", "512-840-7835", "janedoe78@gmail.com", "$2y$10$WfqoFNZklPAtdhLirfihueFz8DWEubV8Bke3FEmZxd3hqG4okuaSG"),
("Riley", "Jenkins", "2001-03-06", "512-923-0692", "rileyjen@gmail.com", "$2y$10$8FpFlZbhmrpvD8Twarbdv.8tJxrKpkmAnyoWKsJXnzHlxq/nK3fW6");

-- create 3 instructors
INSERT INTO Instructors (UserID, Profession) VALUES
(1001, "Coach"),
(1002, "Trainer"),
(1003, "Swim Instructor");

-- create 3 facilities
INSERT INTO Facilities (Facility_Name, Address, Phone_Number, Facility_Type) VALUES
("FusionFitness Downtown","123 Main St, Austin, TX 78101","512-555-1234","Gym"),
("FusionFitness South Congress","1500 S Congress Ave, Austin, TX 78700","512-255-3079","Gym"),
("FusionFitness North Austin Center","11234 N Lamar Blv, Austin, TX 77361","512-675-3443","Training Center");

-- create 3 classes, one for each facility
INSERT INTO Classes (InstructID, FacilityID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, title, Description) VALUES
(null,1000,"2026-01-01","08:00:00","09:00:00","15", "Rock Climbing", "Class for beginners! Learn how to start climbing!"),
(null,1001,"2026-01-01","12:00:00","14:00:00","5", "Running", "Advanced level only! Half a marathon preparation"),
(null,1002,"2026-01-30","19:00:00","21:00:00","1", "Workout", "Beginner level, learn how to start your workout routine");

-- create 3 equipments, one for each facility
INSERT INTO Equipment (FacilityID, Amount, Equipment_Name, Maintenance_Notes) VALUES
(1000,10,"Dumbbell Set","All in working condition"),
(1001,5,"Spinning Bicycles","All in working condition"),
(1002,10,"Horizontal Bars","All in working conditions");

-- create 3 Reservations
INSERT INTO Reservations (ClassID, UserID) VALUES
(1000,1002),
(1001,1001),
(1002,1000);

-- create 3 equipment reservations
INSERT INTO Equipment_Reservations (ClassID, EquipmentID) VALUES
(1000,1000),
(1001,1001),
(1002,1002);


SELECT * FROM Users;
SELECT * FROM Instructors;
SELECT * FROM Facilities;
SELECT * FROM Classes;
SELECT * FROM Equipment;
SELECT * FROM Reservations;
SELECT * FROM Equipment_Reservations;
