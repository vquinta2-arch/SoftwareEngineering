// Toggle password visibility
document.getElementById("togglePassword").addEventListener("click", function (e) {
  e.preventDefault();
  const passwordInput = document.getElementById("password");
  const toggleBtn = document.getElementById("togglePassword");
  
  if (passwordInput.type === "password") {
    passwordInput.type = "text";
    toggleBtn.textContent = "😨";
  } else {
    passwordInput.type = "password";
    toggleBtn.textContent = "👁️";
  }
});

document.getElementById("loginForm").addEventListener("submit", function (e) {
  const email = document.getElementById("email").value.trim();
  const password = document.getElementById("password").value;
  const error = document.getElementById("error");

  error.textContent = "";

  // Robust Email Regex: Checks for standard user@domain.extension format
  const emailRegex = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;

  // Password Regex:
  // ^(?=.*[0-9])       -> Must contain at least one number
  // ^(?=.*[!@#$%^&*])  -> Must contain at least one special character
  // .{8,}              -> Must be at least 8 characters long
  const passwordRegex = /^(?=.*[a-zA-Z])(?=.*\d)(?=.*[!@#$%^&*])[A-Za-z\d!@#$%^&*]{8,}$/;

  // 1. Check Email Validity
  if (!emailRegex.test(email)) {
    error.textContent = "Please enter a valid email address (e.g., name@example.com).";
    e.preventDefault();
    return;
  }

  // 2. Check Password Complexity and Length
  if (!passwordRegex.test(password)) {
    error.textContent = "Password must be at least 8 characters long and include at least one number, one character, and one special character.";
    e.preventDefault();
    return;
  }
});
