USE FusionFitness;

# Passwords not hashed: default1, turducken, missingPers0ns, w@lk1ngs!
# In Order:
# $2y$10$Qb9al0sSn6bdH37zxuuZ8.BHvO20Zac7MMHr9Y5gNW0XZLTSqclo2
# $2y$10$ckof7pwGDhRAXBQUMfd4pe8Of6JXj5NxP3X4PNCdN3vemh.diqyPq
# $2y$10$WfqoFNZklPAtdhLirfihueFz8DWEubV8Bke3FEmZxd3hqG4okuaSG
# $2y$10$8FpFlZbhmrpvD8Twarbdv.8tJxrKpkmAnyoWKsJXnzHlxq/nK3fW6

-- create a default user, 3 instructor users, and 3 facility manager users, done manually because of password hashing.
  
-- INSERT INTO Users (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password) VALUES
-- Regular user (will register for all classes)
-- ('Default', 'User', '2000-05-12', '512-555-0001', 'default@gmail.com', 'def@ult123'),

-- Instructors
-- ('Alice', 'Green', '1990-03-10', '512-555-0002', 'alice@gmail.com', 'gR33nD@y!'),
-- ('Bob', 'Jenkins', '1985-07-21', '512-555-0003', 'bob@gmail.com', 'LER000Y!4'),
-- ('Carol', 'Strength', '1992-11-04', '512-555-0004', 'carol@gmail.com', 'P@tr1ckSt@r.'),

-- Facility Managers	
-- ('Dave', 'Smith', '1980-01-15', '512-555-0005', 'dave@fusion.com', 'F0rmula1Rul3z.'),
-- ('Eve', 'Riley', '1983-09-18', '512-555-0006', 'eve@fusion.com', 'B3nj@min01232003'),	
-- ('Frank', 'Jones', '1978-06-30', '512-555-0007', 'frank@fusion.com', 'Gr1ll	&R0ck@!');

-- create 3 instructors
INSERT INTO Instructors (UserID, Profession) VALUES
(1001, 'Yoga Instructor'),
(1002, 'HIIT Coach'),
(1003, 'Strength Trainer');

-- create 3 facilities
INSERT INTO Facilities (Facility_Name, Address, Phone_Number, Facility_Type) VALUES
("FusionFitness Downtown","123 Main St, Austin, TX 78101","512-555-1234","Gym"),
("FusionFitness South Congress","1500 S Congress Ave, Austin, TX 78700","512-255-3079","Gym"),
("FusionFitness North Austin Center","11234 N Lamar Blv, Austin, TX 77361","512-675-3443","Training Center");

-- create 3 Facility Managers
INSERT INTO FacilityManagers (UserID, FacilityID) VALUES
(1004, 1000),
(1005, 1001),
(1006, 1002);

-- create 10 Rooms
INSERT INTO FacilityRooms (FacilityID, Room_Name, Capacity, Description) VALUES
-- Facility 1000
(1000, 'Room A', 30, 'Main workout room'),
(1000, 'Room B', 20, 'Yoga studio'),
(1000, 'Room C', 25, 'Strength room'),

-- Facility 1001
(1001, 'Room A', 30, 'Main workout room'),
(1001, 'Room B', 20, 'Spin studio'),
(1001, 'Room C', 25, 'HIIT room'),

-- Facility 1002
(1002, 'Room A', 40, 'Training hall'),
(1002, 'Room B', 20, 'Mobility room'),
(1002, 'Room C', 15, 'Private coaching'),

-- Extra room (Facility 1000)
(1000, 'Room D', 10, 'Personal training');

-- create 5 prior classes
INSERT INTO Classes
(InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES
(1000, 1000, 1000, '2026-02-09', '08:00', '09:00', 20, 'Morning Yoga', 'Relaxing yoga'),
(1001, 1001, 1003, '2026-02-10', '10:00', '11:00', 25, 'Spin Basics', 'Beginner spin'),
(1002, 1002, 1006, '2026-02-11', '12:00', '13:00', 30, 'Strength 101', 'Intro lifting'),
(1000, 1000, 1001, '2026-02-12', '14:00', '15:00', 20, 'Stretch Flow', 'Flexibility focus'),
(1001, 1001, 1004, '2026-02-12', '16:00', '17:00', 25, 'HIIT Burn', 'High intensity');

-- create 10 current classes
INSERT INTO Classes
(InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES
(1002, 1002, 1007, '2026-02-16', '08:00', '09:00', 30, 'Power Lifting', 'Heavy lifts'),
(1000, 1000, 1002, '2026-02-17', '10:00', '11:00', 20, 'Core Training', 'Abs & stability'),
(1001, 1001, 1005, '2026-02-18', '11:00', '13:00', 25, 'Spin Advanced', 'High resistance'),
(1002, 1002, 1008, '2026-02-19', '14:00', '15:00', 30, 'Athletic Conditioning', 'Performance'),
(1000, 1000, 1009, '2026-02-20', '16:00', '17:00', 10, '1-on-1 Training', 'Personal session'),
(1001, 1001, 1003, '2026-02-16', '10:00', '11:00', 25,'Endurance Spin', 'Cardio endurance focus'),
(1002, 1002, 1006, '2026-02-17', '12:00', '13:00', 30,'Strength Circuits', 'Full-body circuit training'),
(1000, 1000, 1000, '2026-02-18', '14:00', '15:00', 20,'Vinyasa Yoga', 'Flow-based yoga class'),
(1001, 1001, 1004, '2026-02-19', '16:00', '17:00', 25,'HIIT Express', 'Fast-paced HIIT workout'),
(1002, 1002, 1007, '2026-02-20', '18:00', '19:00', 30,'Advanced Lifting', 'Progressive overload training');

-- create 3 equipments, one for each facility
INSERT INTO Equipment (FacilityID, Amount, Equipment_Name, Maintenance_Notes) VALUES
(1000, 10, 'Dumbbells', 'Inspect monthly'),
(1000, 5, 'Treadmills', 'Lubricate belts'),

(1001, 12, 'Kettlebells', 'Check handles'),
(1001, 8, 'Spin Bikes', 'Tire pressure'),

(1002, 6, 'Power Racks', 'Bolt inspection'),
(1002, 15, 'Resistance Bands', 'Replace worn bands');

-- create 3 Reservations, create 2 more additional past reservations (before Feb 13th), create 10 reservations for week of Feb 16th
INSERT INTO Reservations (ClassID, UserID)
SELECT ClassID, 1000
FROM Classes;

SELECT * FROM Users;
SELECT * FROM Instructors;
SELECT * FROM Facilities;
SELECT * FROM Classes;
SELECT * FROM Equipment;
SELECT * FROM Reservations;
