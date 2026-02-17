# FitAustin
Creating a website for a fake comapny that has multiple faciltiies where people can sign up for classes with and without instructors.

Link to project: (http://165.227.0.86/Sprint2/home_page.html)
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

### Home Page:
The landing page serves as the main entry point for users and includes: 
- Fixed navigation header with links to login, classes, and about sections
- Hero section with prominent call to action buttons (Browse Classes, Sign Up)
- Features grid showcasing six key platform benefits
- Glass-morphism design elements (frosted glass cards and buttons)
- Smooth CSS animations and hover effects
- Fully responsive design for mobile and desktop
- Navigation flow: directs users to login Log_In.html), class browsing inventory_page.html), or registration registration.html)

### Inventory Page (Manage Classes):
The inventory page serves as a comprehensive class management system for FitAustin. This page allows users to view, add, and drop workout classes across multiple facilities in Austin.

**Key Features:**
- **Add/Drop Classes**: Users can add or drop classes by selecting a facility, entering the class name, choosing the class type, and specifying the date/time. The form connects to the backend through PHP which handles database operations.
- **Search Functionality**: Real-time search feature allows users to filter classes by name, type, or instructor.
- **Upcoming Classes Display**: Shows all classes the user is enrolled in with detailed information including date, time, and facility location. Each class has a "Drop" button for quick removal.
- **View All Registered Classes**: Shows all the users that have signed up for classes and which ones with relevant information.
- **Class History**: Displays previously attended classes with completion dates and facility information.
- **Class Types by Location**: Interactive category cards showcasing different fitness types available around Austin (Yoga, Pilates, HIIT, Dance, Strength Training, Cycling). This will further be improved later on.

**Design Approach:**
- Modern, aesthetic card-based layout with gradient backgrounds and smooth animations
- Responsive design that adapts to mobile and desktop screens
- Color-coded badges for different class types for easy visual identification
- Google Fonts (Poppins) and Font Awesome icons for a polished, professional look
- Purple gradient theme that creates a premium fitness studio vibe

**Database Integration:**
The page connects to the FitAustin database through `manage_class.php`, which handles:
- Looking up facilities by name from the Facilities table
- Finding classes based on title, facility, date, and time from the Classes table
- Adding/removing reservations in the Reservations table
- Error handling for invalid inputs or missing data

All class data matches the test data in `DB_Test_Data.sql` and `test_reservations.sql`, including the three main classes: Rock Climbing, Running, and Workout, each at different FitAustin locations.

### Login & Register Pages:
Standard login and register pages with links that let you switch to either one. input validation to only permit valid emails, passwords that meet the appropriate criteria and prevents empty fields from being sent. upon submitting a form the database then either adds the current user or validates if the email and password exist in the database before granting access to the inventory page.

### Database:
Database is made using MySQL, with tables for Users, Instructors, Classes, Facilities, Reservations, Equipment, and Equipment Reservations.
All IDs made for these tables start at an integer value of 1000.
- Users table stores a User ID, email, first & last name, password (hashed), Date of Birth, and phone nummber.
- Instructors table stores a Instructor ID, the User ID of the instructor & what profession they are.
- Classes table stores a Class ID, the Instructor ID of the instructor, the Class Date, the Capacity of the Class, the Title of the class, a description and a Start & End time for the Class.
- Facilities table stores a Facility ID, a Facility Name, an Address, a Phone number, and the type of facility.
- Reservations table stores a Class ID & a Users ID.
- Equipment table stores a Equipment ID, a Facility ID, an amount of the equipment stored, the name of the equipment, and maintence notes.
- Equipment Reservations stores a Class ID & a Equipment ID.
- Reservation History stores past reservations for users.

---
## Known Issues & Bugs:
- None for now! :)
---
## Unfinished Features:
- No way to become an instructor through the website.
- Users get directly to the same pages without changes in between them.
- Database is not fully fleshed out, missing auto-removal, procedures, class types, etc.
- No way to create classes, facility rooms, equipment, and etc. for allowed parties.

---
## How to Setup:
- Download MySQL and Apache to a given server or where you plan to host the server.
- Download the DB_Setup file and run it on the given platform.
- Download remaining files besides README, DB_Test_Data, and test_registration.
- Create a .env file with the credentials to access the database (host, user, password for the user, database name)
---
## Authors
- Vinicius Quintana
- Ethan Moyer
- Jacqueline Perales
- Abdulnasser Alimi
- Khadeja Mohsin
