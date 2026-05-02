function createSignupConfetti() {
  const layer = document.createElement('div');
  layer.className = 'celebration-layer';
  document.body.appendChild(layer);

  const colors = ['#3b82f6', '#22c55e', '#f59e0b', '#ec4899', '#8b5cf6'];
  for (let index = 0; index < 48; index += 1) {
    const piece = document.createElement('span');
    piece.className = 'confetti-piece';
    piece.style.left = `${Math.random() * 100}%`;
    piece.style.background = colors[index % colors.length];
    piece.style.animationDelay = `${Math.random() * 0.4}s`;
    layer.appendChild(piece);
  }

  window.setTimeout(() => layer.remove(), 2200);
}

const togglePasswordButton = document.getElementById("togglePassword");
if (togglePasswordButton) {
  togglePasswordButton.addEventListener("click", function (e) {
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
}

const toggleConfirmPasswordButton = document.getElementById("toggleConfirmPassword");
if (toggleConfirmPasswordButton) {
  toggleConfirmPasswordButton.addEventListener("click", function (e) {
    e.preventDefault();
    const confirmPasswordInput = document.getElementById("confirm_password");
    const toggleBtn = document.getElementById("toggleConfirmPassword");

    if (confirmPasswordInput.type === "password") {
      confirmPasswordInput.type = "text";
      toggleBtn.textContent = "😨";
    } else {
      confirmPasswordInput.type = "password";
      toggleBtn.textContent = "👁️";
    }
  });
}

const registerForm = document.getElementById("registerForm");
if (registerForm) {
  registerForm.addEventListener("submit", function (e) {
    const firstName = document.getElementById("firstName").value.trim();
    const lastName = document.getElementById("lastName").value.trim();
    const email = document.getElementById("email").value.trim();
    const password = document.getElementById("password").value;
    const error = document.getElementById("error");
    const confirm_password = document.getElementById("confirm_password").value;

    error.textContent = "";

    const nameRegex = /^[a-zA-Z\s\-]+$/;
    if (!nameRegex.test(firstName)) {
      error.textContent = "First name can only contain letters, spaces, and hyphens.";
      e.preventDefault();
      return;
    }

    if (!nameRegex.test(lastName)) {
      error.textContent = "Last name can only contain letters, spaces, and hyphens.";
      e.preventDefault();
      return;
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    const passwordRegex = /^(?=.*[a-zA-Z])(?=.*\d)(?=.*[^a-zA-Z\d\s]).{8,}$/;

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
    }
  });
}

if (document.body.dataset.celebrateSignup === 'true') {
  createSignupConfetti();
}
