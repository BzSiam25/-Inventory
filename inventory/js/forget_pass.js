document.addEventListener("DOMContentLoaded", () => {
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
  // Form elements
  const resetPasswordForm = document.getElementById("resetPasswordForm")
  const empIdInput = document.getElementById("emp_id")
  const newPasswordInput = document.getElementById("new_password")
  const togglePasswordBtn = document.getElementById("togglePassword")
  const passwordStrengthFill = document.getElementById("passwordStrengthFill")
  const passwordStrengthText = document.getElementById("passwordStrengthText")

  // Add input focus effects for enhanced UI
  const formInputs = document.querySelectorAll(".form-control")
  formInputs.forEach((input) => {
    input.addEventListener("focus", function () {
      this.parentElement.classList.add("focused")
    })

    input.addEventListener("blur", function () {
      this.parentElement.classList.remove("focused")

      // Simple validation on blur
      if (this.value.trim() !== "") {
        this.classList.add("is-valid")
        this.classList.remove("is-invalid")
      } else if (this.hasAttribute("required")) {
        this.classList.add("is-invalid")
        this.classList.remove("is-valid")
      }
    })
  })

  // Toggle password visibility
  if (togglePasswordBtn) {
    togglePasswordBtn.addEventListener("click", function () {
      const type = newPasswordInput.getAttribute("type") === "password" ? "text" : "password"
      newPasswordInput.setAttribute("type", type)

      // Toggle the eye icon
      if (type === "text") {
        this.innerHTML = `
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-slash" viewBox="0 0 16 16">
            <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7.028 7.028 0 0 0-2.79.588l.77.771A5.944 5.944 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.134 13.134 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755-.165.165-.337.328-.517.486l.708.709z"/>
            <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829l.822.822zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829z"/>
            <path d="M3.35 5.47c-.18.16-.353.322-.518.487A13.134 13.134 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7.029 7.029 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12-.708.708z"/>
          </svg>
        `
      } else {
        this.innerHTML = `
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye" viewBox="0 0 16 16">
            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8zM1.173 8a13.133 13.133 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.133 13.133 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8z"/>
            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0z"/>
          </svg>
        `
      }
    })
  }

  // Password strength meter
  if (newPasswordInput && passwordStrengthFill && passwordStrengthText) {
    newPasswordInput.addEventListener("input", function () {
      const password = this.value
      let strength = 0
      let strengthText = ""
      let color = ""

      // Calculate password strength
      if (password.length >= 8) strength += 1
      if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength += 1
      if (password.match(/\d/)) strength += 1
      if (password.match(/[^a-zA-Z\d]/)) strength += 1

      // Set strength text and color
      switch (strength) {
        case 0:
          strengthText = ""
          color = "#f5f5f5"
          passwordStrengthFill.style.width = "0%"
          break
        case 1:
          strengthText = "Weak"
          color = "#f44336"
          passwordStrengthFill.style.width = "25%"
          break
        case 2:
          strengthText = "Fair"
          color = "#ff9800"
          passwordStrengthFill.style.width = "50%"
          break
        case 3:
          strengthText = "Good"
          color = "#2196f3"
          passwordStrengthFill.style.width = "75%"
          break
        case 4:
          strengthText = "Strong"
          color = "#4caf50"
          passwordStrengthFill.style.width = "100%"
          break
      }

      passwordStrengthFill.style.backgroundColor = color
      passwordStrengthText.textContent = strengthText
      passwordStrengthText.style.color = color
    })
  }

  // Form validation
  if (resetPasswordForm) {
    resetPasswordForm.addEventListener("submit", function (event) {
      let isValid = true

      // Validate Employee ID
      if (empIdInput.value.trim() === "") {
        empIdInput.classList.add("is-invalid")
        isValid = false
      } else {
        empIdInput.classList.add("is-valid")
      }

      // Validate New Password
      if (newPasswordInput.value.trim() === "") {
        newPasswordInput.classList.add("is-invalid")
        isValid = false
      } else if (newPasswordInput.value.length < 6) {
        newPasswordInput.classList.add("is-invalid")

        // Create or update error message
        let errorMsg = document.getElementById("password-error")
        if (!errorMsg) {
          errorMsg = document.createElement("div")
          errorMsg.id = "password-error"
          errorMsg.className = "invalid-feedback"
          newPasswordInput.parentNode.appendChild(errorMsg)
        }
        errorMsg.textContent = "Password must be at least 6 characters long."

        isValid = false
      } else {
        newPasswordInput.classList.add("is-valid")
      }

      // If form is not valid, prevent submission and show shake animation
      if (!isValid) {
        event.preventDefault()
        resetPasswordForm.classList.add("shake-animation")
        setTimeout(() => {
          resetPasswordForm.classList.remove("shake-animation")
        }, 500)
      } else {
        // Add loading state to button
        const submitBtn = this.querySelector('button[type="submit"]')
        submitBtn.innerHTML =
          '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Resetting...'
        submitBtn.disabled = true
      }
    })
  }

  // Add CSS for focused state
  const style = document.createElement("style")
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
      background: linear-gradient(to right, #c62828, #d32f2f);
      transform: scaleX(0);
      transition: transform 0.3s ease;
    }
    
    .focused.active::after {
      transform: scaleX(1);
    }
  `
  document.head.appendChild(style)
})
