# Fusion Fitness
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
## Recent Updates (Current Session):
- ✅ **Profile Page Created**: New user dashboard showing upcoming/past classes, stats, and drop functionality
- ✅ **Authentication Flow Updated**: Login and registration now redirect to profile page
- ✅ **Date Formatting Fixed**: Implemented PHP DateTime formatting to properly display dates (prevents code injection)
- ✅ **Drop Class Feature**: Fully functional with form submission and status feedback
- ✅ **Status Banner System**: Toast notifications for user feedback (success/error/warning)
- ✅ **Code Organization**: Separated HTML/CSS/PHP concerns for maintainability
- ✅ **UI Improvements**: Updated inventory page labels and IDs for clarity
- ✅ **Demo File**: Created profile_dual_demo.html for previewing without PHP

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
The inventory page serves as a comprehensive class management system for FusionFitness. This page allows users to view, add, and drop workout classes across multiple facilities in Austin.

**Key Features:**
- **Add/Drop Classes**: Users can add or drop classes by selecting a facility, entering the class name, choosing the class type, and specifying the date/time. The form connects to the backend through PHP which handles database operations.
- **Search Functionality**: Real-time search feature allows users to filter classes by name, type, or instructor.
- **Reserved Classes Display**: Shows all classes the user is enrolled in with detailed information including date, time, and facility location. Each class has a "Drop" button for quick removal.
- **Available Classes**: Displays available classes that users can register for with all relevant details.
- **Class Types by Location**: Interactive category cards showcasing different fitness types available around Austin (Yoga, Pilates, HIIT, Dance, Strength Training, Cycling). This will further be improved later on.

**Recent Updates:**
- UI labels and IDs updated for clarity:
  - "Upcoming Classes" → "Reserved Classes" (more accurate for user's enrolled classes)
  - "Class History" → "Available Classes" (showing available classes to register for)
- JavaScript references updated to match new element IDs (`reservedClasses`, `availableClasses`)

**Design Approach:**
- Modern, aesthetic card-based layout with gradient backgrounds and smooth animations
- Responsive design that adapts to mobile and desktop screens
- Color-coded badges for different class types for easy visual identification
- Google Fonts (Poppins) and Font Awesome icons for a polished, professional look
- Purple gradient theme that creates a premium fitness studio vibe

**Database Integration:**
The page connects to the FusionFitness database through `manage_class.php`, which handles:
- Looking up facilities by name from the Facilities table
- Finding classes based on title, facility, date, and time from the Classes table
- Adding/removing reservations in the Reservations table
- Error handling for invalid inputs or missing data

All class data matches the test data in `DB_Test_Data.sql`, including the three main classes: Rock Climbing, Running, and Workout, each at different FusionFitness locations.

### Login & Register Pages:
Standard login and register pages with links that let you switch to either one. Input validation to only permit valid emails, passwords that meet the appropriate criteria and prevents empty fields from being sent. Upon submitting a form the database either adds the new user or validates if the email and password exist in the database.

**Updated Flow:**
- After successful login → redirects to **profile_dual.php** (user's dashboard)
- After successful registration → redirects to **profile_dual.php** (user's dashboard)
- Users now see their personalized profile as the starting page after authentication

### Profile Page (profile_dual.php):
The profile page now serves as the user's dashboard and starting page after login/registration. It provides a comprehensive overview of their fitness journey.

**Key Features:**
- **User Profile Card**: Displays user's name, email, and quick action buttons to browse classes or view all reservations
- **Statistics Dashboard**: Shows three key metrics:
  - Upcoming Classes count
  - Completed Classes count
  - Total Reservations count
- **Upcoming Classes Panel**: Shows all future classes with:
  - Class title and facility name
  - Properly formatted date and time (e.g., "Feb 14, 2026 at 9:00 AM - 10:00 AM")
  - Drop Class button for quick removal
- **Class History Panel**: Displays past classes with dates (scrollable for many past classes)
- **Status Banner**: Toast notification system that displays feedback messages:
  - Success (green): "Class dropped successfully", "Class added successfully"
  - Warning (yellow): "You are already registered for this class", "This class is full", "Time conflict"
  - Error (red): "Cannot register for a past class", "An error occurred"
  - Auto-hides after 4 seconds with smooth animations

**Technical Implementation:**
- **Code Organization**: PHP logic separated from HTML/CSS for cleaner maintenance
  - All database queries and data preparation in profile_dual.php
  - HTML template embedded in the same PHP file
  - CSS styling in profile_dual.css
- **Date Formatting**: Uses PHP DateTime::createFromFormat() to convert database dates to user-friendly format
  - Prevents code injection by formatting on server-side (not HTML)
  - Consistent formatting across all date displays
- **Form Submission**: Drop button uses POST form submission to manage_class.php with:
  - action=drop parameter
  - classId value for database deletion
  - Automatic redirect back to profile with status parameter (?status=dropped)

**Demo Version:**
For development/preview purposes without PHP installed, see `profile_dual_demo.html` with sample data showing the full layout and styling.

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

---
## Known Issues & Bugs:
- PHP not installed on development machines - for preview use `profile_dual_demo.html` with sample data
- To run profile_dual.php locally, PHP server setup required (see Setup section)
---
## Unfinished Features:
- No way to become an instructor through the website
- Database is not fully fleshed out, missing auto-removal procedures, class types, etc.
- Profile page status banner could be enhanced with additional message types
- Equipment reservation system not yet integrated into UI
- User profile editing/customization features
---
## How to Setup:

### Database Setup:
- Download MySQL and Apache to a given server or where you plan to host the server
- Download the DB_Setup file and run it on the given platform
- Download remaining files besides README & DB_Test_Data
- Create a .env file with the credentials to access the database:
  ```
  DB_HOST=localhost
  DB_USER=your_username
  DB_PASS=your_password
  DB_NAME=fitnessstudio
  ```

### Running Locally (For Development):

**Option 1: With PHP installed (Recommended)**
1. Install PHP from [php.net](https://www.php.net/downloads)
2. Add PHP to your system PATH
3. Navigate to the project directory in terminal/PowerShell
4. Run: `php -S localhost:8000`
5. Open browser and go to: `http://localhost:8000/home_page.html`

**Option 2: Without PHP (Preview Only)**
- Open `profile_dual_demo.html` directly in browser to see profile page layout with sample data
- All static pages (home_page.html, inventory_page.html) can be opened directly
- Login/registration and database features require PHP

**Option 3: Using Apache/XAMPP**
- Download and install XAMPP or similar AMP stack
- Place project files in htdocs folder
- Start Apache and MySQL services
- Access via: `http://localhost/path_to_project/`
---
## Authors
- Vinicius Quintana
- Ethan Moyer
- Khadeja Mohsin
- Abdulnasser Alimi
- Jacqueline Perales

