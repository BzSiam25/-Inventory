document.addEventListener("DOMContentLoaded", () => {
  // Form elements
  const registerForm = document.getElementById("registerForm");
  const empIdInput = document.getElementById("emp_id");
  const nameInput = document.getElementById("name");
  const passwordInput = document.getElementById("password");
  const factoryNameSelect = document.getElementById("factory_name");
  const isAdminCheckbox = document.getElementById("is_admin");
  const factorySelect = document.getElementById("factory-select");
  const togglePasswordBtn = document.getElementById("togglePassword");

  // Add input focus effects for enhanced UI
  const formInputs = document.querySelectorAll(".form-control, .form-select");
  formInputs.forEach((input) => {
    input.addEventListener("focus", function () {
      this.parentElement.classList.add("focused");
    });

    input.addEventListener("blur", function () {
      this.parentElement.classList.remove("focused");

      // Simple validation on blur
      if (this.value.trim() !== "") {
        this.classList.add("is-valid");
        this.classList.remove("is-invalid");
      } else if (this.hasAttribute("required")) {
        this.classList.add("is-invalid");
        this.classList.remove("is-valid");
      }
    });
  });

  // Function to toggle the visibility of the factory select field

  const successAlert = document.querySelector(".alert-success");
  const errorAlert = document.querySelector(".alert-danger");
  if (successAlert) {
    setTimeout(() => {
      window.location.href = "login.php";
    }, 2000);
  }
  if (errorAlert) {
    setTimeout(() => {
      errorAlert.style.transition = "opacity 0.5s ease";
      errorAlert.style.opacity = "0";

      // Remove element after fade out completes
      setTimeout(() => {
        errorAlert.remove();
      }, 500);
    }, 4000);
  }

  function toggleFactorySelect() {
    if (isAdminCheckbox.checked) {
      factorySelect.style.display = "none";
      factoryNameSelect.removeAttribute("required");
    } else {
      factorySelect.style.display = "block";
      factoryNameSelect.setAttribute("required", "required");
    }
  }

  // Add event listener to the checkbox
  isAdminCheckbox.addEventListener("change", toggleFactorySelect);

  // Initialize visibility based on initial checkbox state
  toggleFactorySelect();

  const passwordStrengthFill = document.getElementById("passwordStrengthFill");
  const passwordStrengthText = document.getElementById("passwordStrengthText");

  // Toggle password visibility
  if (togglePasswordBtn) {
    togglePasswordBtn.addEventListener("click", function () {
      const type =
        passwordInput.getAttribute("type") === "password" ? "text" : "password";
      passwordInput.setAttribute("type", type);

      // Toggle eye icon
      if (type === "text") {
        this.innerHTML = `
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-slash" viewBox="0 0 16 16">
            <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7.028 7.028 0 0 0-2.79.588l.77.771A5.944 5.944 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.134 13.134 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755-.165.165-.337.328-.517.486l.708.709z"/>
            <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829l.822.822zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829z"/>
            <path d="M3.35 5.47c-.18.16-.353.322-.518.487A13.134 13.134 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7.029 7.029 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12-.708.708z"/>
          </svg>
        `;
      } else {
        this.innerHTML = `
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye" viewBox="0 0 16 16">
            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8zM1.173 8a13.133 13.133 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.133 13.133 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8z"/>
            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0z"/>
          </svg>
        `;
      }
    });
  }

  // Password strength meter
  if (passwordInput && passwordStrengthFill && passwordStrengthText) {
    passwordInput.addEventListener("input", function () {
      const password = this.value;
      let strength = 0;
      let strengthText = "";
      let color = "";
      const meterContainer = this.closest(".mb-3").querySelector(
        ".password-strength-meter"
      );

      // Show/hide meter container based on input
      if (password.length > 0) {
        meterContainer.style.display = "block";
      } else {
        meterContainer.style.display = "none";
        return;
      }

      // Calculate password strength
      if (password.length >= 8) strength += 1;
      if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength += 1;
      if (password.match(/\d/)) strength += 1;
      if (password.match(/[^a-zA-Z\d]/)) strength += 1;

      // Set strength text and color
      switch (strength) {
        case 0:
          strengthText = "Very Weak";
          color = "#dc3545"; // Red
          passwordStrengthFill.style.width = "25%";
          break;
        case 1:
          strengthText = "Weak";
          color = "#fd7e14"; // Orange
          passwordStrengthFill.style.width = "50%";
          break;
        case 2:
          strengthText = "Fair";
          color = "#ffc107"; // Yellow
          passwordStrengthFill.style.width = "75%";
          break;
        case 3:
          strengthText = "Good";
          color = "#17a2b8"; // Teal
          passwordStrengthFill.style.width = "85%";
          break;
        case 4:
          strengthText = "Strong";
          color = "#28a745"; // Green
          passwordStrengthFill.style.width = "100%";
          break;
      }

      // Apply styles
      passwordStrengthFill.style.backgroundColor = color;
      passwordStrengthFill.style.width = passwordStrengthFill.style.width; // Force reflow
      passwordStrengthText.textContent = strengthText;
      passwordStrengthText.style.color = color;
    });
  }

  // Form validation
  if (registerForm) {
    registerForm.addEventListener("submit", function (event) {
      let isValid = true;

      // Validate Employee ID
      if (empIdInput.value.trim() === "") {
        empIdInput.classList.add("is-invalid");
        isValid = false;
      } else {
        empIdInput.classList.add("is-valid");
      }

      // Validate Name
      if (nameInput.value.trim() === "") {
        nameInput.classList.add("is-invalid");
        isValid = false;
      } else {
        nameInput.classList.add("is-valid");
      }

      // Validate Password
      if (passwordInput.value.trim() === "") {
        passwordInput.classList.add("is-invalid");
        isValid = false;
      } else if (passwordInput.value.length < 6) {
        passwordInput.classList.add("is-invalid");

        // Create or update error message
        let errorMsg = document.getElementById("password-error");
        if (!errorMsg) {
          errorMsg = document.createElement("div");
          errorMsg.id = "password-error";
          errorMsg.className = "invalid-feedback";
          passwordInput.parentNode.appendChild(errorMsg);
        }
        errorMsg.textContent = "Password must be at least 6 characters long.";

        isValid = false;
      } else {
        passwordInput.classList.add("is-valid");
      }

      // Validate Factory Name (only if not admin)
      if (!isAdminCheckbox.checked && factoryNameSelect.value === "") {
        factoryNameSelect.classList.add("is-invalid");
        isValid = false;
      } else if (!isAdminCheckbox.checked) {
        factoryNameSelect.classList.add("is-valid");
      }

      // If form is not valid, prevent submission and show shake animation
      if (!isValid) {
        event.preventDefault();
        registerForm.classList.add("shake-animation");
        setTimeout(() => {
          registerForm.classList.remove("shake-animation");
        }, 500);
      } else {
        // Add loading state to button
        const submitBtn = this.querySelector('button[type="submit"]');
        submitBtn.innerHTML =
          '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Registering...';
        submitBtn.disabled = true;
      }
    });
  }

  // Add CSS for focused state
  const style = document.createElement("style");
  style.textContent = `
          .focused {
              position: relative;
          }
          
          .focused::after {
              content: '';
              position: absolute;
              bottom: -2px;
              left: 0;
              width: 100%;
              height: 2px;
              background: linear-gradient(to right, #1a237e, #3949ab);
              transform: scaleX(0);
              transition: transform 0.3s ease;
          }
          
          .focused.active::after {
              transform: scaleX(1);
          }
      `;
  document.head.appendChild(style);
});
