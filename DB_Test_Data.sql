USE FitAustin;

-- INSERT INTO Users (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password) VALUES
-- Regular user
-- ('Ethan', 'Moyer', '2005-07-25', '512-555-0001', 'emoyer1@stedwards.edu', 'D3f@ult_Us3r_1!'),
-- ('Khadeja', 'Mohsin', '2003-09-11', '737-900-2981', 'kmohsin@stedwards.edu', 'Khadeja@123'),

-- Instructors
-- ('Alice', 'Green', '1990-03-10', '512-555-0002', 'alice@fitaustin.com', 'Al1c3_Gr33n_2026!'),
-- ('Bob', 'Jenkins', '1985-07-21', '512-555-0003', 'bob@fitaustin.com', 'B0b_J3nk1ns_2026!'),
-- ('Carol', 'Strength', '1992-11-04', '512-555-0004', 'carol@fitaustin.com', 'C@r0l_Str3ngth_2026!'),

-- Facility Managers	
-- ('Dave', 'Smith', '1980-01-15', '512-555-0005', 'dave@fitaustin.com', 'D@v3_5m1th_2026!'),
-- ('Eve', 'Riley', '1983-09-18', '512-555-0006', 'eve@fitaustin.com', 'Ev3_R1l3y_2026!'),	
-- ('Frank', 'Jones', '1978-06-30', '512-555-0007', 'frank@fitaustin.com', 'Fr@nk_J0n3s_2026!'),

-- New Instructors
-- ('Grace', 'Hopper', '1995-12-09', '512-555-0008', 'grace@fitaustin.com', 'Gr@c3H0pp3r!'),
-- ('Hank', 'Pym', '1988-01-15', '512-555-0009', 'hank@fitaustin.com', 'H@nkPym2026!'),
-- ('Ivy', 'Isley', '1993-05-20', '512-555-0010', 'ivy@fitaustin.com', 'IvyI5l3y_Pl@nt!'),

-- New Facility Managers
-- ('Jack', 'Sparrow', '1980-06-09', '512-555-0011', 'jack@fitaustin.com', 'J@ck5p@rr0w_1!'),
-- ('Kara', 'Zor-El', '1996-09-22', '512-555-0012', 'kara@fitaustin.com', 'K@r@Z0r_El_1!'),
-- ('Lex', 'Luthor', '1985-04-10', '512-555-0013', 'lex@fitaustin.com', 'L3xLuth0r_2026!'),

-- New Admins
-- ('Max', 'Rockatansky', '1979-05-14', '512-555-0014', 'max@fitaustin.com', 'M@dm@x_R0ckatansky1!'),
-- ('Nina', 'Williams', '1988-02-18', '512-555-0015', 'nina@fitaustin.com', 'N1n@W1ll_T3kk3n1!'),
-- ('Oscar', 'Isaac', '1979-03-09', '512-555-0016', 'oscar@fitaustin.com', '0sc@r_P03_D@m3r0n!');

-- create 6 instructors
INSERT INTO Instructors (UserID, Profession) VALUES
(1001, 'Yoga Instructor'),
(1002, 'HIIT Coach'),
(1003, 'Strength Trainer'),
(1007, 'Pilates Instructor'),
(1008, 'CrossFit Coach'),
(1009, 'Zumba Instructor');

-- create 6 facilities
INSERT INTO Facilities (Facility_Name, Address, Phone_Number, Facility_Type) VALUES
("FitAustin Downtown","123 Main St, Austin, TX 78101","512-555-1234","Gym"),
("FitAustin South Congress","1500 S Congress Ave, Austin, TX 78700","512-255-3079","Gym"),
("FitAustin North Austin Center","11234 N Lamar Blv, Austin, TX 77361","512-675-3443","Training Center"),
("FitAustin West Campus","2500 Rio Grande St, Austin, TX 78705","512-555-5678","Gym"),
("FitAustin East Side","1100 E 6th St, Austin, TX 78702","512-555-9012","Gym"),
("FitAustin Mueller","4500 Mueller Blvd, Austin, TX 78723","512-555-3456","Training Center");

-- create 6 Facility Managers
INSERT INTO FacilityManagers (UserID, FacilityID) VALUES
(1004, 1000),
(1005, 1001),
(1006, 1002),
(1010, 1003),
(1011, 1004),
(1012, 1005);

-- create 3 Admins
INSERT INTO Admins (UserID) VALUES
(1013),
(1014),
(1015);


-- create 20 Rooms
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
(1000, 'Room D', 10, 'Personal training'),

-- Facility 1003
(1003, 'Room A', 30, 'Main workout room'),
(1003, 'Room B', 20, 'Pilates studio'),
(1003, 'Room C', 25, 'Zumba room'),

-- Facility 1004
(1004, 'Room A', 40, 'CrossFit area'),
(1004, 'Room B', 25, 'Lifting platform'),
(1004, 'Room C', 20, 'Cardio zone'),

-- Facility 1005
(1005, 'Room A', 35, 'Main workout room'),
(1005, 'Room B', 20, 'Yoga studio'),
(1005, 'Room C', 25, 'Spin room'),
-- Extra room for new facility
(1005, 'Room D', 15, 'Recovery lounge');


-- create equipment for each facility
INSERT INTO Equipment (FacilityID, Amount, Equipment_Name, Maintenance_Notes) VALUES
-- Facility 1000 (Downtown)
(1000, 10, 'Dumbbells', 'Inspect monthly'),
(1000, 5, 'Treadmills', 'Lubricate belts'),
(1000, 3, 'Bench Press', 'Check cable tension'),

-- Facility 1001 (South Congress)
(1001, 12, 'Kettlebells', 'Check handles'),
(1001, 8, 'Spin Bikes', 'Tire pressure'),
(1001, 4, 'Rowing Machines', 'Clean tracks'),

-- Facility 1002 (North Austin)
(1002, 6, 'Power Racks', 'Bolt inspection'),
(1002, 15, 'Resistance Bands', 'Replace worn bands'),
(1002, 5, 'Medicine Balls', 'Check for leaks'),

-- Facility 1003 (West Campus)
(1003, 20, 'Yoga Mats', 'Sanitize weekly'),
(1003, 10, 'Pilates Balls', 'Check inflation'),
(1003, 4, 'Ellipticals', 'Inspect pedals'),

-- Facility 1004 (East Side)
(1004, 15, 'Bumper Plates', 'Inspect for cracks'),
(1004, 8, 'Barbells', 'Oil sleeves'),
(1004, 5, 'Jump Ropes', 'Check cable wear'),

-- Facility 1005 (Mueller)
(1005, 10, 'Stability Balls', 'Check inflation'),
(1005, 12, 'Foam Rollers', 'Inspect for dents'),
(1005, 6, 'TRX Straps', 'Check anchor points');

SELECT * FROM Users;
SELECT * FROM Instructors;
SELECT * FROM FacilityManagers;
SELECT * FROM Admins;
SELECT * FROM Facilities;
SELECT * FROM Classes;
SELECT * FROM Equipment;
SELECT * FROM Reservations;
