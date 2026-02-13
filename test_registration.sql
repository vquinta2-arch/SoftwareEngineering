-- This file contains SQL entries for testing class conflicts in the FusionFitness database.

USE FusionFitness;

-- New Classes for Testing Conflicts (Date: 2026-02-25)
-- Using existing Facility 1000 and Room 1000, Instructor 1000

-- 1. Base Class: 10:00 AM - 11:30 AM
INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES (1000, 1000, 1000, '2026-02-25', '10:00:00', '11:30:00', 20, 'Morning Yoga', 'Conflict Test Base');

-- 2. Conflict: Overlaps End (11:00 AM - 12:00 PM)
INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES (1001, 1000, 1001, '2026-02-25', '11:00:00', '12:00:00', 15, 'Pilates', 'Overlap End');

-- 3. Conflict: Overlaps Start (09:30 AM - 10:30 AM)
INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES (1002, 1000, 1002, '2026-02-25', '09:30:00', '10:30:00', 12, 'HIIT', 'Overlap Start');

-- 4. Conflict: Completely Within (10:15 AM - 11:15 AM)
INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES (1000, 1000, 1000, '2026-02-25', '10:15:00', '11:15:00', 10, 'Core Blaster', 'Completely Within');

-- 5. Conflict: Completely Covers (09:00 AM - 12:00 PM)
INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES (1001, 1000, 1001, '2026-02-25', '09:00:00', '12:00:00', 25, 'Endurance Cycling', 'Completely Covers');

-- 6. Non-Conflicting: Same Day, Different Time (02:00 PM - 03:00 PM)
INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES (1002, 1000, 1002, '2026-02-25', '14:00:00', '15:00:00', 30, 'Afternoon Session', 'No Conflict');

-- 7. Class at Capacity
-- 6. Non-Conflicting: Same Day, Different Time (02:00 PM - 03:00 PM)
INSERT INTO Classes (InstructID, FacilityID, FacilityRoomID, Class_Date, Class_Start_Time, Class_End_Time, Capacity, Title, Description)
VALUES (1002, 1000, 1002, '2026-02-25', '14:00:00', '15:00:00', 1, '1-on-1 Lifting Session', 'Capacity Conflict');

INSERT INTO Reservations (ClassID, UserID)
VALUES (1027, 1002)
