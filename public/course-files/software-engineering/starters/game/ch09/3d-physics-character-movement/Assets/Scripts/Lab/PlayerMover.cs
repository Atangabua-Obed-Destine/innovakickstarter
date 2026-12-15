using UnityEngine;
using UnityEngine.InputSystem;

// Moves a person with a CharacterController: walk relative to the camera, gravity, jump, push crates.
[RequireComponent(typeof(CharacterController))]
public class PlayerMover : MonoBehaviour
{
    [SerializeField] float walkSpeed = 5f;       // metres per second
    [SerializeField] float turnSpeed = 720f;     // degrees per second
    [SerializeField] float jumpHeight = 1.2f;    // metres
    [SerializeField] float gravity = -20f;       // m/s per second; stronger than the real -9.81 feels better in games
    [SerializeField] float pushPower = 2f;
    [SerializeField] Transform cameraTransform;  // empty = use Camera.main

    CharacterController controller;
    InputAction moveAction;
    InputAction jumpAction;
    float verticalSpeed;                         // only the up/down part of our velocity

    void Awake()
    {
        controller = GetComponent<CharacterController>();
        if (cameraTransform == null && Camera.main != null) cameraTransform = Camera.main.transform;
    }

    void Start()
    {
        // Project-wide actions from the InputSystem_Actions asset.
        moveAction = InputSystem.actions.FindAction("Move");
        jumpAction = InputSystem.actions.FindAction("Jump");
        if (moveAction == null || jumpAction == null)
        {
            Debug.LogError("PlayerMover: the Move or Jump action is missing from InputSystem_Actions.", this);
            enabled = false;
        }
    }

    void Update()
    {
        Vector2 input = moveAction.ReadValue<Vector2>();   // x = left/right, y = forward/back, each -1..1

        // TODO 1: camera-relative directions. Copy the camera's forward and right arrows,
        //         flatten them (y = 0) and normalise them. Why normalise? Read the lesson.
        Vector3 forward = Vector3.forward;
        Vector3 right = Vector3.right;

        // TODO 2: combine them with the input (forward with input.y, right with input.x).
        //         Clamp the result to length 1 so diagonals are not faster.
        Vector3 move = Vector3.zero;

        // TODO 3: gravity and jumping. CharacterController.Move does NOT add gravity for you.
        //   - On the ground and falling? Set verticalSpeed to a small -2, so the controller stays grounded.
        //   - On the ground and Jump WasPressedThisFrame? Set verticalSpeed to the speed that reaches
        //     jumpHeight: Mathf.Sqrt(jumpHeight * -2f * gravity).
        //   - Every frame: gravity changes verticalSpeed (remember Time.deltaTime).

        // TODO 4: ONE call to controller.Move per frame, with the walking part (move * walkSpeed)
        //         plus the up/down part, all multiplied by Time.deltaTime.

        // TODO 5: if move is not zero, turn smoothly towards it:
        //         Quaternion.RotateTowards(current rotation, Quaternion.LookRotation(move), turnSpeed * Time.deltaTime).
    }

    // Called by the CharacterController when Move bumps into a collider.
    void OnControllerColliderHit(ControllerColliderHit hit)
    {
        // TODO 6: push crates, following the example on the Unity manual page for OnControllerColliderHit
        //         (link in Resources). Careful: that example still uses the old name `velocity`.
        //         In Unity 6 the property is `linearVelocity`.
    }
}
