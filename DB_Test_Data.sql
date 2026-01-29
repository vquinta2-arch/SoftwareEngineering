USE fusionfitness;

-- create a default user, and 3 instructor users.
INSERT INTO Users (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password) VALUES
("default", "account", "2026-01-29", "512-432-5656", "default@gmail.com", "default1"),
("John", "Green", "2005-01-04", "512-221-8731", "johng23@gmail.com", "turducken"),
("default", "account", "2026-01-29", "512-432-5656", "default@gmail.com", "default1"),
("default", "account", "2026-01-29", "512-432-5656", "default@gmail.com", "default1");

-- create 3 instructors
INSERT INTO Instructors () VALUES
();


-- create 3 facilities
INSERT INTO Facilities () VALUES
();

-- create 3 classes, one for each facility
INSERT INTO Classes () VALUES
();

-- create 3 equipments, one for each facility
INSERT INTO Equipment () VALUES
();

-- create 3 equipment reservations
INSERT INTO Equipment_Reservations () VALUES
();

