# Fusion Fitness
Creating a website for a fake comapny that has multiple faciltiies where people can sign up for classes with and without instructors.

Link to project: (http://165.227.0.86/Sprint1/home_page.html)
---
## Overview:
This was a project for a Software Engineering class that was focused around the idea of reservation systems. So we decided to make 
a fitness company has multiple facilities which registered users could then sign up for classes at those facilties. Passwords 
are hashed and are stored encrypted on the database. 

These classes can be created with or without an instructor, which will be a registered user who has been made an instructor on the
website. Classes can reserve equipment for their classes, provided that there is enough equipment for the timeslot of the class.

Equipment is a per location basis, one facility may have 5 treadmills while another has none. 

---
## How It's Made:
Tech Used: HTML, CSS, PHP, MySQL, JavaScript

Add info on how the project were made.

Database was made using MySQL, with a table for Users, Classes, Facilities, Reseervations, Equipment, and Equipment Reservations.
This is then interpreted on a droplet using php & Apache. An .env file is used to hide.

login page and registration were made with html and input validation was done with javascript in order to make sure that a valid email and password were used and that no fields were left blank
---
## Known Issues & Bugs:
- None for now! :)
---
## Unfinished Features:
- Signed users all lead to the same info when logging in.
- No way to become an instructor through the website.
- Database is not fully fleshed out, missing auto-removal, procedures, class types, etc.

---
## How to Setup:
- Download MySQL and Apache to a given server or where you plan to host the server.
- Download the DB_Setup file and run it on the given platform.
- Download remaining files besides README & DB_Test_Data.
- Create a .env file with the credentials to access the database (host, user, password for the user, database name)
---
## Authors
- Vinicius Quintana
- Ethan Moyer
- Jacqueline Perales
- Abdulnasser Alimi
- Khadeja Mohsin
