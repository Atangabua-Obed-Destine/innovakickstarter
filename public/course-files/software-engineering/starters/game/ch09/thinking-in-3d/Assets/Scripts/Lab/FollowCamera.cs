using UnityEngine;

// Follows a target from behind and above, like a chase camera. Put it on the Main Camera.
public class FollowCamera : MonoBehaviour
{
    [SerializeField] Transform target;
    [Tooltip("Where the camera sits in the TARGET's local space: x = right, y = up, z = forward. Negative z = behind.")]
    [SerializeField] Vector3 offset = new Vector3(0f, 3f, -6f);
    [Tooltip("Seconds to catch up. Small = tight, big = floaty.")]
    [SerializeField] float smoothTime = 0.25f;
    [SerializeField] Vector3 lookAtOffset = new Vector3(0f, 1f, 0f);
    [Tooltip("The experiment in step 9: add the offset in world space instead.")]
    [SerializeField] bool offsetInWorldSpace = false;

    Vector3 velocity; // SmoothDamp remembers its speed here between frames

    // LateUpdate runs after every Update, so the target has already moved this frame.
    void LateUpdate()
    {
        if (target == null) return;

        // TODO 1: where does the camera WANT to be?
        //   Normal (local space): turn `offset` from the target's local space into a world position.
        //   Transform has a method that turns a local POINT into a world point: it is in the lesson.
        //   Experiment (offsetInWorldSpace): simply add the offset to the target's position.
        Vector3 desired = transform.position;

        // TODO 2: move smoothly towards `desired` with Vector3.SmoothDamp(current, desired, ref velocity, smoothTime).

        // TODO 3: look at the target plus lookAtOffset, so we look at the rider, not the wheels.
    }
}
