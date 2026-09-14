document.addEventListener("DOMContentLoaded", () => {
  const successAlert = document.querySelector(".alert-success");
  const errorAlert = document.querySelector(".alert-danger");
  
  // Auto-redirect to login on successful password reset
  if (successAlert) {
    setTimeout(() => {
      window.location.href = "login.php";
    }, 2000);
  }
  
  // Auto-fade error messages
  if (errorAlert) {
    setTimeout(() => {
      errorAlert.style.transition = "opacity 0.5s ease";
      errorAlert.style.opacity = "0";
      setTimeout(() => {
        errorAlert.remove();
      }, 500);
    }, 5000);
  }

  // Form elements
  const resetPasswordForm = document.getElementById("resetPasswordForm");
  const empIdInput = document.getElementById("emp_id");
  const newPasswordInput = document.getElementById("new_password");
  const togglePasswordBtn = document.getElementById("togglePassword");
  const passwordStrengthFill = document.getElementById("passwordStrengthFill");
  const passwordStrengthText = document.getElementById("passwordStrengthText");

  // Input focus effects
  const formInputs = document.querySelectorAll(".field, .form-control");
  formInputs.forEach((input) => {
    input.addEventListener("focus", function () {
      this.parentElement.classList.add("focused");
    });

    input.addEventListener("blur", function () {
      this.parentElement.classList.remove("focused");

      if (this.value.trim() !== "") {
        this.classList.add("is-valid");
        this.classList.remove("is-invalid");
      } else if (this.hasAttribute("required")) {
        this.classList.add("is-invalid");
        this.classList.remove("is-valid");
      }
    });
  });

  // Toggle password visibility
  if (togglePasswordBtn && newPasswordInput) {
    togglePasswordBtn.addEventListener("click", function () {
      const isPassword = newPasswordInput.getAttribute("type") === "password";
      newPasswordInput.setAttribute("type", isPassword ? "text" : "password");

      const pwi = document.getElementById("pwi");
      if (pwi) {
        pwi.className = isPassword ? "far fa-eye-slash" : "far fa-eye";
      } else {
        this.innerHTML = isPassword
          ? '<i class="far fa-eye-slash"></i>'
          : '<i class="far fa-eye"></i>';
      }
    });
  }

  // Password strength meter
  if (newPasswordInput && passwordStrengthFill && passwordStrengthText) {
    newPasswordInput.addEventListener("input", function () {
      const password = this.value;
      let strength = 0;
      let strengthText = "";
      let color = "";

      if (password.length >= 6) strength += 1;
      if (password.length >= 8) strength += 1;
      if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength += 1;
      if (password.match(/\d/)) strength += 1;
      if (password.match(/[^a-zA-Z\d]/)) strength += 1;

      switch (strength) {
        case 0:
          strengthText = "";
          color = "#e2e8f0";
          passwordStrengthFill.style.width = "0%";
          break;
        case 1:
          strengthText = "Very Weak";
          color = "#ef4444";
          passwordStrengthFill.style.width = "20%";
          break;
        case 2:
          strengthText = "Weak";
          color = "#f97316";
          passwordStrengthFill.style.width = "40%";
          break;
        case 3:
          strengthText = "Fair";
          color = "#eab308";
          passwordStrengthFill.style.width = "60%";
          break;
        case 4:
          strengthText = "Good";
          color = "#3b82f6";
          passwordStrengthFill.style.width = "80%";
          break;
        case 5:
          strengthText = "Strong";
          color = "#22c55e";
          passwordStrengthFill.style.width = "100%";
          break;
      }

      passwordStrengthFill.style.backgroundColor = color;
      passwordStrengthText.textContent = strengthText;
      passwordStrengthText.style.color = color;
    });
  }

  // Form submission validation
  if (resetPasswordForm) {
    resetPasswordForm.addEventListener("submit", function (event) {
      let isValid = true;

      // Validate Employee ID
      if (!empIdInput || empIdInput.value.trim() === "") {
        if (empIdInput) empIdInput.classList.add("is-invalid");
        isValid = false;
      } else {
        empIdInput.classList.remove("is-invalid");
        empIdInput.classList.add("is-valid");
      }

      // Validate New Password
      if (!newPasswordInput || newPasswordInput.value.trim() === "") {
        if (newPasswordInput) newPasswordInput.classList.add("is-invalid");
        isValid = false;
      } else if (newPasswordInput.value.length < 6) {
        newPasswordInput.classList.add("is-invalid");

        let errorMsg = document.getElementById("password-error");
        if (!errorMsg) {
          errorMsg = document.createElement("div");
          errorMsg.id = "password-error";
          errorMsg.className = "text-danger mt-1";
          errorMsg.style.fontSize = "0.72rem";
          newPasswordInput.closest(".form-group").appendChild(errorMsg);
        }
        errorMsg.textContent = "Password must be at least 6 characters long.";
        isValid = false;
      } else {
        newPasswordInput.classList.remove("is-invalid");
        newPasswordInput.classList.add("is-valid");
      }

      if (!isValid) {
        event.preventDefault();
        resetPasswordForm.classList.add("shake-animation");
        setTimeout(() => {
          resetPasswordForm.classList.remove("shake-animation");
        }, 500);
      } else {
        const submitBtn = this.querySelector('button[type="submit"]');
        if (submitBtn) {
          submitBtn.innerHTML =
            '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Resetting...';
          setTimeout(() => {
            submitBtn.disabled = true;
          }, 50);
        }
      }
    });
  }
});
