using UnityEngine;

// Drives the delivery tricycle around a loop of stops,
// for example Stop_Nkwen -> Stop_Mile4 -> Stop_CommercialAvenue -> back to Stop_Nkwen.
public class TricycleDriver : MonoBehaviour
{
    [SerializeField] Transform[] stops;
    [SerializeField] float speed = 4f;            // metres per second
    [SerializeField] float arriveRadius = 0.3f;   // closer than this counts as "arrived"
    [Tooltip("-1 = as fast as the laptop can. Try 30, then 60, and compare the lap times.")]
    [SerializeField] int testFrameRate = -1;
    [SerializeField] bool drawArrows = true;

    int next;                  // index of the stop we are driving to
    float lapStartTime = -1f;  // -1 = no lap started yet

    void Start()
    {
        if (testFrameRate > 0)
        {
            QualitySettings.vSyncCount = 0;          // otherwise the screen's refresh rate wins
            Application.targetFrameRate = testFrameRate;
        }
        if (stops == null || stops.Length == 0)
        {
            Debug.LogError("TricycleDriver: drag at least one stop into the Stops list.", this);
            enabled = false;
        }
    }

    void Update()
    {
        Transform target = stops[next];

        // TODO 1: make the arrow from the tricycle to the target (the target's position minus my position).
        //         Keep it flat: set its y to 0, so the tricycle never tries to fly or dig.
        Vector3 toTarget = Vector3.zero;

        // TODO 2: if the arrow is no longer than arriveRadius, we have arrived:
        //         call ArriveAt(next) and return.

        // TODO 3: turn the arrow into a direction of length 1, and move along it
        //         `speed` metres per SECOND, not per frame. You need Time.deltaTime.

        // TODO 4: face the way we drive with Quaternion.LookRotation(direction).
        //         Never type numbers into rotation.x, y, z or w.

        if (drawArrows)
        {
            Debug.DrawRay(transform.position, transform.forward * 2f, Color.blue); // my nose: local forward, shown in world space
            Debug.DrawLine(transform.position, target.position, Color.yellow);    // the arrow to the next stop
        }
    }

    void ArriveAt(int index)
    {
        Debug.Log($"Arrived at {stops[index].name}");

        if (index == 0)
        {
            if (lapStartTime >= 0f) Debug.Log($"Lap time: {Time.time - lapStartTime:F2} s at about {1f / Time.smoothDeltaTime:F0} fps");
            lapStartTime = Time.time;
        }

        // TODO 5: choose the next stop. After the last stop, go back to stop 0.
    }
}
