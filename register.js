
document.getElementById("registerForm").addEventListener("submit", function (e) {
  const email = document.getElementById("email").value.trim();
  const password = document.getElementById("password").value;
  // const phone_number = document.getElementById('phone').value;
  const error = document.getElementById("error");
  const confirm_password = document.getElementById("confirm_password").value;

  error.textContent = "";

  // Email validation regex
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  // Password validation regex
  // At least 8 chars, one number, one special character
  const passwordRegex = /^(?=.*[a-zA-Z])(?=.*\d)(?=.*[!@#$%^&*])[A-Za-z\d!@#$%^&*]{8,}$/;

  if (!emailRegex.test(email)) {
    error.textContent = "Please enter a valid email address.";
    e.preventDefault();
    return;
  }

  if (password.length < 8) {
    error.textContent = "Password must be at least 8 characters long.";
    e.preventDefault();
    return;
  }

  if (!passwordRegex.test(password)) {
    error.textContent =
      "Password must include at least one number, one character, and one special character.";
    e.preventDefault();
    return;
  }

  if (password !== confirm_password) {
    error.textContent = "Passwords do not match.";
    e.preventDefault();
    return;
  }
});
